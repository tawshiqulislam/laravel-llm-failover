<?php

namespace TawshiqulIslam\LlmFailover\Tests\Unit;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use TawshiqulIslam\LlmFailover\Exceptions\MissingApiKeyException;
use TawshiqulIslam\LlmFailover\Exceptions\ProviderRequestException;
use TawshiqulIslam\LlmFailover\Tests\TestCase;

class GeminiDriverTest extends TestCase
{
    protected function fakeSuccess(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => ['parts' => [['text' => 'Hello there!']], 'role' => 'model'],
                        'finishReason' => 'STOP',
                    ],
                ],
                'usageMetadata' => [
                    'promptTokenCount' => 12,
                    'candidatesTokenCount' => 5,
                    'cachedContentTokenCount' => 3,
                ],
            ]),
        ]);
    }

    public function test_successful_response_matches_the_documented_schema(): void
    {
        $this->fakeSuccess();

        $result = $this->driver('gemini')->send('gemini-2.5-flash', 'Be helpful.', $this->history());

        $this->assertSame('Hello there!', $result['reply']);
        $this->assertFalse($result['is_fallback']);
        $this->assertNull($result['error']);
        $this->assertSame(12, $result['usage']['input_tokens']);
        $this->assertSame(5, $result['usage']['output_tokens']);
        $this->assertSame(3, $result['usage']['cached_input_tokens']);
        $this->assertSame('gemini-2.5-flash', $result['model']);
        $this->assertSame('gemini', $result['driver']);
    }

    public function test_api_key_is_sent_as_a_header_and_never_in_the_url(): void
    {
        $this->fakeSuccess();

        $this->driver('gemini')->send('gemini-2.5-flash', 'Be helpful.', $this->history());

        Http::assertSent(function (Request $request): bool {
            return $request->hasHeader('x-goog-api-key', 'test-gemini-key')
                && ! str_contains($request->url(), 'key=');
        });
    }

    public function test_consecutive_roles_are_collapsed_and_assistant_maps_to_model(): void
    {
        $this->fakeSuccess();

        $this->driver('gemini')->send('gemini-2.5-flash', 'Be helpful.', [
            ['role' => 'user', 'content' => 'First'],
            ['role' => 'user', 'content' => 'Second'],
            ['role' => 'assistant', 'content' => 'Reply'],
            ['role' => 'user', 'content' => ''],
            ['role' => 'user', 'content' => 'Third'],
        ]);

        Http::assertSent(function (Request $request): bool {
            $contents = $request->data()['contents'];

            return count($contents) === 3
                && $contents[0]['role'] === 'user'
                && $contents[0]['parts'][0]['text'] === "First\nSecond"
                && $contents[1]['role'] === 'model'
                && $contents[1]['parts'][0]['text'] === 'Reply'
                && $contents[2]['role'] === 'user'
                && $contents[2]['parts'][0]['text'] === 'Third';
        });
    }

    public function test_system_instruction_is_omitted_when_blank(): void
    {
        $this->fakeSuccess();

        $this->driver('gemini')->send('gemini-2.5-flash', '  ', $this->history());

        Http::assertSent(fn (Request $request): bool => ! array_key_exists('systemInstruction', $request->data()));
    }

    public function test_blank_model_falls_back_to_the_configured_default(): void
    {
        $this->fakeSuccess();

        $result = $this->driver('gemini')->send('', 'Be helpful.', $this->history());

        $this->assertSame('gemini-2.5-flash', $result['model']);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'gemini-2.5-flash:generateContent'));
    }

    public function test_missing_api_key_throws_before_any_request_is_made(): void
    {
        Http::fake();
        config()->set('llm-failover.drivers.gemini.api_key', null);

        try {
            $this->driver('gemini')->send('gemini-2.5-flash', 'Be helpful.', $this->history());
            $this->fail('Expected MissingApiKeyException.');
        } catch (MissingApiKeyException $exception) {
            $this->assertStringContainsString('GEMINI_API_KEY', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_rate_limit_returns_graceful_fallback_after_retries(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => 'quota'], 429),
        ]);

        $result = $this->driver('gemini')->send('gemini-2.5-flash', 'Be helpful.', $this->history());

        $this->assertTrue($result['is_fallback']);
        $this->assertStringContainsString('temporarily unavailable', $result['error']);
        $this->assertSame(config('llm-failover.failover.fallback_reply'), $result['reply']);
        Http::assertSentCount(3); // initial attempt + 2 retries
    }

    public function test_any_server_error_is_retried_and_returns_a_graceful_fallback(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => 'insufficient storage'], 507),
        ]);

        $result = $this->driver('gemini')->send('gemini-2.5-flash', 'Be helpful.', $this->history());

        $this->assertTrue($result['is_fallback']);
        Http::assertSentCount(3);
    }

    public function test_network_error_returns_graceful_fallback(): void
    {
        Http::fake(function (): void {
            throw new ConnectionException('Connection timed out');
        });

        $result = $this->driver('gemini')->send('gemini-2.5-flash', 'Be helpful.', $this->history());

        $this->assertTrue($result['is_fallback']);
        $this->assertStringContainsString('Network or timeout', $result['error']);
    }

    public function test_empty_response_returns_graceful_fallback(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [],
                'promptFeedback' => ['blockReason' => 'SAFETY'],
            ]),
        ]);

        $result = $this->driver('gemini')->send('gemini-2.5-flash', 'Be helpful.', $this->history());

        $this->assertTrue($result['is_fallback']);
        $this->assertStringContainsString('empty response', $result['error']);
    }

    public function test_non_retryable_error_throws_without_retrying(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => 'bad request'], 400),
        ]);

        try {
            $this->driver('gemini')->send('gemini-2.5-flash', 'Be helpful.', $this->history());
            $this->fail('Expected ProviderRequestException.');
        } catch (ProviderRequestException $exception) {
            $this->assertSame('gemini', $exception->driver());
            $this->assertSame(400, $exception->status());
            $this->assertSame('{"error":"bad request"}', $exception->responseBody());
            $this->assertStringNotContainsString('bad request', $exception->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_history_without_usable_messages_is_rejected(): void
    {
        Http::fake();

        $this->expectException(InvalidArgumentException::class);

        $this->driver('gemini')->send('gemini-2.5-flash', 'Be helpful.', [
            ['role' => 'user', 'content' => '   '],
        ]);
    }

    public function test_malformed_history_message_is_rejected_with_a_clear_error(): void
    {
        Http::fake();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('index [0]');

        $this->driver('gemini')->send('gemini-2.5-flash', 'Be helpful.', ['not-an-array']);
    }

    public function test_history_is_validated_before_the_api_key(): void
    {
        Http::fake();
        config()->set('llm-failover.drivers.gemini.api_key', null);

        $this->expectException(InvalidArgumentException::class);

        $this->driver('gemini')->send('gemini-2.5-flash', 'Be helpful.', []);
    }

    public function test_temperature_can_be_omitted_for_models_that_do_not_accept_it(): void
    {
        $this->fakeSuccess();
        config()->set('llm-failover.drivers.gemini.temperature', null);

        $this->driver('gemini')->send('gemini-2.5-flash', 'Be helpful.', $this->history());

        Http::assertSent(
            fn (Request $request): bool => ! array_key_exists('temperature', $request->data()['generationConfig'])
        );
    }

    public function test_multiple_text_parts_are_concatenated(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    ['content' => ['parts' => [['text' => 'Part one. '], ['text' => 'Part two.']]]],
                ],
            ]),
        ]);

        $result = $this->driver('gemini')->send('gemini-2.5-flash', 'Be helpful.', $this->history());

        $this->assertSame('Part one. Part two.', $result['reply']);
    }
}
