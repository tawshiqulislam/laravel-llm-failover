<?php

namespace TawshiqulIslam\LlmFailover\Tests\Unit;

use JsonException;
use PHPUnit\Framework\TestCase;

class PostmanCollectionTest extends TestCase
{
    /**
     * @return array<string, mixed>
     *
     * @throws JsonException
     */
    protected function collection(): array
    {
        $path = dirname(__DIR__, 2).'/postman/laravel-llm-failover.postman_collection.json';

        return json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, mixed>  $collection
     * @return array<string, mixed>
     */
    protected function item(array $collection, string $name): array
    {
        foreach ($collection['item'] as $item) {
            if (($item['name'] ?? null) === $name) {
                return $item;
            }
        }

        $this->fail("Postman item [{$name}] was not found.");
    }

    public function test_collection_is_valid_json_with_the_expected_provider_variables(): void
    {
        $collection = $this->collection();
        $variables = array_column($collection['variable'], 'value', 'key');

        $this->assertSame(
            'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            $collection['info']['schema'],
        );
        $this->assertSame('gemini-2.5-flash', $variables['GEMINI_MODEL']);
        $this->assertSame('gpt-4o-mini', $variables['OPENAI_MODEL']);
        $this->assertSame('claude-opus-4-8', $variables['ANTHROPIC_MODEL']);
        $this->assertArrayHasKey('GEMINI_BASE_URL', $variables);
        $this->assertArrayHasKey('OPENAI_BASE_URL', $variables);
        $this->assertArrayHasKey('ANTHROPIC_BASE_URL', $variables);
    }

    public function test_gemini_request_keeps_the_api_key_out_of_the_url(): void
    {
        $item = $this->item($this->collection(), 'Gemini - Generate Content');
        $headers = array_column($item['request']['header'], 'value', 'key');

        $this->assertSame('{{GEMINI_API_KEY}}', $headers['x-goog-api-key']);
        $this->assertStringNotContainsString('key=', $item['request']['url']['raw']);
    }

    public function test_openai_request_uses_the_same_token_limit_field_as_the_driver(): void
    {
        $item = $this->item($this->collection(), 'OpenAI - Chat Completions');
        $body = json_decode($item['request']['body']['raw'], true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(256, $body['max_completion_tokens']);
        $this->assertArrayNotHasKey('max_tokens', $body);
    }

    public function test_every_request_has_a_key_guard_and_response_tests(): void
    {
        foreach ($this->collection()['item'] as $item) {
            $listeners = array_column($item['event'], 'script', 'listen');

            $this->assertArrayHasKey('prerequest', $listeners, $item['name']);
            $this->assertArrayHasKey('test', $listeners, $item['name']);
            $this->assertNotEmpty($listeners['prerequest']['exec'], $item['name']);
            $this->assertNotEmpty($listeners['test']['exec'], $item['name']);
        }
    }
}
