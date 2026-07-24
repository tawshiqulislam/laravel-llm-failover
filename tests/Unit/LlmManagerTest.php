<?php

namespace TawshiqulIslam\LlmFailover\Tests\Unit;

use Illuminate\Support\Facades\Http;
use TawshiqulIslam\LlmFailover\Contracts\LlmDriverInterface;
use TawshiqulIslam\LlmFailover\Drivers\AnthropicDriver;
use TawshiqulIslam\LlmFailover\Drivers\GeminiDriver;
use TawshiqulIslam\LlmFailover\Drivers\OpenAiDriver;
use TawshiqulIslam\LlmFailover\Exceptions\UnsupportedDriverException;
use TawshiqulIslam\LlmFailover\Facades\Llm;
use TawshiqulIslam\LlmFailover\Tests\TestCase;

class LlmManagerTest extends TestCase
{
    public function test_default_driver_comes_from_the_configuration(): void
    {
        $this->assertInstanceOf(GeminiDriver::class, $this->manager()->driver());

        config()->set('llm-failover.default', 'openai');
        $this->app->forgetInstance(\TawshiqulIslam\LlmFailover\LlmManager::class);

        $this->assertInstanceOf(OpenAiDriver::class, $this->manager()->driver());
    }

    public function test_every_bundled_driver_resolves_by_name(): void
    {
        $this->assertInstanceOf(GeminiDriver::class, $this->manager()->driver('gemini'));
        $this->assertInstanceOf(OpenAiDriver::class, $this->manager()->driver('openai'));
        $this->assertInstanceOf(AnthropicDriver::class, $this->manager()->driver('anthropic'));
    }

    public function test_unknown_driver_throws_a_descriptive_exception(): void
    {
        $this->expectException(UnsupportedDriverException::class);
        $this->expectExceptionMessage('LLM driver [does-not-exist] is not supported');

        $this->manager()->driver('does-not-exist');
    }

    public function test_custom_drivers_can_be_registered_with_extend(): void
    {
        $this->manager()->extend('echo', fn () => new class implements LlmDriverInterface
        {
            public function send(string $model, string $systemPrompt, array $conversationHistory): array
            {
                return [
                    'reply' => 'echo: '.end($conversationHistory)['content'],
                    'is_fallback' => false,
                    'error' => null,
                    'usage' => ['input_tokens' => 0, 'output_tokens' => 0, 'cached_input_tokens' => 0],
                    'model' => 'echo-1',
                    'driver' => 'echo',
                ];
            }
        });

        $result = $this->manager()->driver('echo')->send('', '', $this->history());

        $this->assertSame('echo: Hello!', $result['reply']);
    }

    public function test_custom_drivers_participate_in_the_failover_chain(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([], 503),
        ]);

        $this->manager()->extend('echo', fn () => new class implements LlmDriverInterface
        {
            public function send(string $model, string $systemPrompt, array $conversationHistory): array
            {
                return [
                    'reply' => 'echo saved the day',
                    'is_fallback' => false,
                    'error' => null,
                    'usage' => ['input_tokens' => 0, 'output_tokens' => 0, 'cached_input_tokens' => 0],
                    'model' => 'echo-1',
                    'driver' => 'echo',
                ];
            }
        });

        config()->set('llm-failover.failover.chain', ['gemini', 'echo']);

        $result = $this->app->make(LlmDriverInterface::class)
            ->send('', 'Be helpful.', $this->history());

        $this->assertSame('echo saved the day', $result['reply']);
        $this->assertSame('echo', $result['driver']);
    }

    public function test_facade_sends_through_the_failover_gateway(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'Facade works']]]]],
            ]),
        ]);

        $result = Llm::send('', 'Be helpful.', $this->history());

        $this->assertSame('Facade works', $result['reply']);
        $this->assertSame('gemini', $result['driver']);
    }

    public function test_facade_resolves_specific_drivers(): void
    {
        $this->assertInstanceOf(AnthropicDriver::class, Llm::driver('anthropic'));
    }
}
