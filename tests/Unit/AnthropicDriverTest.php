<?php

namespace TawshiqulIslam\LlmFailover\Tests\Unit;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use TawshiqulIslam\LlmFailover\Tests\TestCase;

class AnthropicDriverTest extends TestCase
{
    protected function fakeSuccess(): void
    {
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [
                    ['type' => 'thinking', 'thinking' => 'Reasoning...'],
                    ['type' => 'text', 'text' => 'Hello from Claude!'],
                ],
                'stop_reason' => 'end_turn',
                'model' => 'claude-opus-4-8',
                'usage' => [
                    'input_tokens' => 30,
                    'output_tokens' => 9,
                    'cache_read_input_tokens' => 11,
                ],
            ]),
        ]);
    }

    public function test_successful_response_extracts_text_blocks_only(): void
    {
        $this->fakeSuccess();

        $result = $this->driver('anthropic')->send('claude-opus-4-8', 'Be helpful.', $this->history());

        $this->assertSame('Hello from Claude!', $result['reply']);
        $this->assertFalse($result['is_fallback']);
        $this->assertSame(30, $result['usage']['input_tokens']);
        $this->assertSame(9, $result['usage']['output_tokens']);
        $this->assertSame(11, $result['usage']['cached_input_tokens']);
        $this->assertSame('claude-opus-4-8', $result['model']);
        $this->assertSame('anthropic', $result['driver']);
    }

    public function test_request_carries_api_key_and_version_headers(): void
    {
        $this->fakeSuccess();

        $this->driver('anthropic')->send('claude-opus-4-8', 'Be helpful.', $this->history());

        Http::assertSent(function (Request $request): bool {
            return $request->hasHeader('x-api-key', 'test-anthropic-key')
                && $request->hasHeader('anthropic-version', '2023-06-01')
                && str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/messages');
        });
    }

    public function test_temperature_is_omitted_unless_explicitly_configured(): void
    {
        $this->fakeSuccess();

        $this->driver('anthropic')->send('claude-opus-4-8', 'Be helpful.', $this->history());

        Http::assertSent(fn (Request $request): bool => ! array_key_exists('temperature', $request->data()));
    }

    public function test_configured_temperature_is_sent_and_clamped_to_the_valid_range(): void
    {
        $this->fakeSuccess();
        config()->set('llm-failover.drivers.anthropic.temperature', 1.5);

        $this->driver('anthropic')->send('claude-opus-4-8', 'Be helpful.', $this->history());

        Http::assertSent(fn (Request $request): bool => $request->data()['temperature'] === 1.0);
    }

    public function test_history_opening_with_an_assistant_turn_is_prefixed_with_a_user_message(): void
    {
        $this->fakeSuccess();

        $this->driver('anthropic')->send('claude-opus-4-8', 'Be helpful.', [
            ['role' => 'assistant', 'content' => 'Welcome! How can I help?'],
            ['role' => 'user', 'content' => 'What are your opening hours?'],
        ]);

        Http::assertSent(function (Request $request): bool {
            $messages = $request->data()['messages'];

            return $messages[0]['role'] === 'user'
                && $messages[1]['role'] === 'assistant'
                && $messages[1]['content'] === 'Welcome! How can I help?'
                && $messages[2]['role'] === 'user';
        });
    }

    public function test_refusal_stop_reason_returns_graceful_fallback(): void
    {
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [],
                'stop_reason' => 'refusal',
                'stop_details' => ['type' => 'refusal', 'category' => null],
            ]),
        ]);

        $result = $this->driver('anthropic')->send('claude-opus-4-8', 'Be helpful.', $this->history());

        $this->assertTrue($result['is_fallback']);
        $this->assertStringContainsString('declined', $result['error']);
    }

    public function test_overloaded_529_returns_graceful_fallback(): void
    {
        Http::fake([
            'api.anthropic.com/*' => Http::response(['error' => ['type' => 'overloaded_error']], 529),
        ]);

        $result = $this->driver('anthropic')->send('claude-opus-4-8', 'Be helpful.', $this->history());

        $this->assertTrue($result['is_fallback']);
        $this->assertStringContainsString('temporarily unavailable', $result['error']);
    }

    public function test_max_tokens_is_always_present(): void
    {
        $this->fakeSuccess();

        $this->driver('anthropic')->send('claude-opus-4-8', 'Be helpful.', $this->history());

        Http::assertSent(fn (Request $request): bool => ($request->data()['max_tokens'] ?? 0) > 0);
    }

    public function test_blank_model_falls_back_to_the_configured_default(): void
    {
        $this->fakeSuccess();

        $result = $this->driver('anthropic')->send('', 'Be helpful.', $this->history());

        $this->assertSame('claude-opus-4-8', $result['model']);
        Http::assertSent(fn (Request $request): bool => $request->data()['model'] === 'claude-opus-4-8');
    }
}
