<?php

namespace TawshiqulIslam\LlmFailover\Tests\Unit;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use TawshiqulIslam\LlmFailover\Exceptions\ProviderRequestException;
use TawshiqulIslam\LlmFailover\Tests\TestCase;

class OpenAiDriverTest extends TestCase
{
    protected function fakeSuccess(): void
    {
        Http::fake([
            'api.openai.com/*' => Http::response([
                'choices' => [
                    [
                        'message' => ['role' => 'assistant', 'content' => 'Hi from OpenAI!'],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => [
                    'prompt_tokens' => 20,
                    'completion_tokens' => 7,
                    'prompt_tokens_details' => ['cached_tokens' => 4],
                ],
            ]),
        ]);
    }

    public function test_successful_response_matches_the_documented_schema(): void
    {
        $this->fakeSuccess();

        $result = $this->driver('openai')->send('gpt-4o-mini', 'Be helpful.', $this->history());

        $this->assertSame('Hi from OpenAI!', $result['reply']);
        $this->assertFalse($result['is_fallback']);
        $this->assertNull($result['error']);
        $this->assertSame(20, $result['usage']['input_tokens']);
        $this->assertSame(7, $result['usage']['output_tokens']);
        $this->assertSame(4, $result['usage']['cached_input_tokens']);
        $this->assertSame('gpt-4o-mini', $result['model']);
        $this->assertSame('openai', $result['driver']);
    }

    public function test_request_uses_bearer_token_and_chat_completions_endpoint(): void
    {
        $this->fakeSuccess();

        $this->driver('openai')->send('gpt-4o-mini', 'Be helpful.', $this->history());

        Http::assertSent(function (Request $request): bool {
            return $request->hasHeader('Authorization', 'Bearer test-openai-key')
                && str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/chat/completions');
        });
    }

    public function test_system_prompt_is_prepended_as_a_system_message(): void
    {
        $this->fakeSuccess();

        $this->driver('openai')->send('gpt-4o-mini', 'You are terse.', [
            ['role' => 'user', 'content' => 'Hello'],
            ['role' => 'assistant', 'content' => 'Hi'],
            ['role' => 'user', 'content' => 'How are you?'],
        ]);

        Http::assertSent(function (Request $request): bool {
            $messages = $request->data()['messages'];

            return $messages[0] === ['role' => 'system', 'content' => 'You are terse.']
                && $messages[1] === ['role' => 'user', 'content' => 'Hello']
                && $messages[2] === ['role' => 'assistant', 'content' => 'Hi']
                && $messages[3] === ['role' => 'user', 'content' => 'How are you?'];
        });
    }

    public function test_rate_limit_returns_graceful_fallback(): void
    {
        Http::fake([
            'api.openai.com/*' => Http::response(['error' => ['type' => 'rate_limit_error']], 429),
        ]);

        $result = $this->driver('openai')->send('gpt-4o-mini', 'Be helpful.', $this->history());

        $this->assertTrue($result['is_fallback']);
        $this->assertStringContainsString('temporarily unavailable', $result['error']);
    }

    public function test_authentication_error_throws_provider_exception(): void
    {
        Http::fake([
            'api.openai.com/*' => Http::response(['error' => ['type' => 'invalid_api_key']], 401),
        ]);

        $this->expectException(ProviderRequestException::class);

        $this->driver('openai')->send('gpt-4o-mini', 'Be helpful.', $this->history());
    }

    public function test_empty_reply_returns_graceful_fallback(): void
    {
        Http::fake([
            'api.openai.com/*' => Http::response([
                'choices' => [['message' => ['role' => 'assistant', 'content' => ''], 'finish_reason' => 'length']],
            ]),
        ]);

        $result = $this->driver('openai')->send('gpt-4o-mini', 'Be helpful.', $this->history());

        $this->assertTrue($result['is_fallback']);
        $this->assertStringContainsString('empty response', $result['error']);
    }

    public function test_refusal_returns_a_graceful_fallback(): void
    {
        Http::fake([
            'api.openai.com/*' => Http::response([
                'choices' => [[
                    'message' => [
                        'role' => 'assistant',
                        'content' => null,
                        'refusal' => 'I cannot help with that request.',
                    ],
                    'finish_reason' => 'stop',
                ]],
            ]),
        ]);

        $result = $this->driver('openai')->send('gpt-4o-mini', 'Be helpful.', $this->history());

        $this->assertTrue($result['is_fallback']);
        $this->assertStringContainsString('declined', $result['error']);
    }

    public function test_temperature_can_be_omitted_for_models_that_do_not_accept_it(): void
    {
        $this->fakeSuccess();
        config()->set('llm-failover.drivers.openai.temperature', null);

        $this->driver('openai')->send('gpt-4o-mini', 'Be helpful.', $this->history());

        Http::assertSent(fn (Request $request): bool => ! array_key_exists('temperature', $request->data()));
    }

    public function test_blank_model_falls_back_to_the_configured_default(): void
    {
        $this->fakeSuccess();

        $result = $this->driver('openai')->send('', 'Be helpful.', $this->history());

        $this->assertSame('gpt-4o-mini', $result['model']);
        Http::assertSent(fn (Request $request): bool => $request->data()['model'] === 'gpt-4o-mini');
    }
}
