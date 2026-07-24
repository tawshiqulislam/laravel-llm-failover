<?php

namespace TawshiqulIslam\LlmFailover\Tests\Unit;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use TawshiqulIslam\LlmFailover\Contracts\LlmDriverInterface;
use TawshiqulIslam\LlmFailover\FailoverGateway;
use TawshiqulIslam\LlmFailover\Tests\TestCase;

class FailoverGatewayTest extends TestCase
{
    protected function gateway(array $chain): LlmDriverInterface
    {
        config()->set('llm-failover.failover.chain', $chain);

        return $this->app->make(FailoverGateway::class);
    }

    protected function fakeGeminiDown(): array
    {
        return ['generativelanguage.googleapis.com/*' => Http::response(['error' => 'quota'], 429)];
    }

    protected function fakeOpenAiUp(): array
    {
        return [
            'api.openai.com/*' => Http::response([
                'choices' => [['message' => ['role' => 'assistant', 'content' => 'OpenAI to the rescue!']]],
                'usage' => ['prompt_tokens' => 5, 'completion_tokens' => 5],
            ]),
        ];
    }

    public function test_falls_over_to_the_next_provider_when_the_primary_is_rate_limited(): void
    {
        Http::fake($this->fakeGeminiDown() + $this->fakeOpenAiUp());

        $result = $this->gateway(['gemini', 'openai'])
            ->send('gemini-2.5-flash', 'Be helpful.', $this->history());

        $this->assertFalse($result['is_fallback']);
        $this->assertSame('OpenAI to the rescue!', $result['reply']);
        $this->assertSame('openai', $result['driver']);
    }

    public function test_secondary_provider_uses_its_own_default_model(): void
    {
        Http::fake($this->fakeGeminiDown() + $this->fakeOpenAiUp());

        $this->gateway(['gemini', 'openai'])
            ->send('gemini-2.5-flash', 'Be helpful.', $this->history());

        Http::assertSent(function (Request $request): bool {
            return str_contains($request->url(), 'api.openai.com')
                && $request->data()['model'] === 'gpt-4o-mini';
        });
    }

    public function test_returns_aggregate_fallback_when_every_provider_fails(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([], 429),
            'api.openai.com/*' => Http::response([], 503),
        ]);

        $result = $this->gateway(['gemini', 'openai'])
            ->send('gemini-2.5-flash', 'Be helpful.', $this->history());

        $this->assertTrue($result['is_fallback']);
        $this->assertStringContainsString('gemini', $result['error']);
        $this->assertStringContainsString('openai', $result['error']);
        $this->assertSame(config('llm-failover.failover.fallback_reply'), $result['reply']);
        $this->assertNull($result['driver']);
    }

    public function test_a_misconfigured_provider_is_skipped_instead_of_breaking_the_chain(): void
    {
        config()->set('llm-failover.drivers.gemini.api_key', null);
        Http::fake($this->fakeOpenAiUp());

        $result = $this->gateway(['gemini', 'openai'])
            ->send('', 'Be helpful.', $this->history());

        $this->assertFalse($result['is_fallback']);
        $this->assertSame('openai', $result['driver']);
    }

    public function test_empty_chain_falls_back_to_the_default_driver(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'Gemini reply']]]]],
            ]),
        ]);

        $result = $this->gateway([])->send('', 'Be helpful.', $this->history());

        $this->assertSame('gemini', $result['driver']);
        $this->assertSame('Gemini reply', $result['reply']);
    }

    public function test_caller_errors_propagate_instead_of_being_swallowed(): void
    {
        Http::fake();

        $this->expectException(InvalidArgumentException::class);

        $this->gateway(['gemini', 'openai'])->send('', 'Be helpful.', []);
    }

    public function test_caller_errors_propagate_even_when_every_provider_is_missing_a_key(): void
    {
        Http::fake();
        config()->set('llm-failover.drivers.gemini.api_key', null);
        config()->set('llm-failover.drivers.openai.api_key', null);

        $this->expectException(InvalidArgumentException::class);

        $this->gateway(['gemini', 'openai'])->send('', 'Be helpful.', []);
    }

    public function test_chain_names_are_normalized_and_duplicates_are_removed(): void
    {
        $gateway = $this->gateway([' Gemini ', 'gemini', 'OPENAI']);

        $this->assertSame(['gemini', 'openai'], $gateway->chain());
    }

    public function test_successful_primary_never_touches_the_secondary(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'Gemini reply']]]]],
            ]),
        ] + $this->fakeOpenAiUp());

        $result = $this->gateway(['gemini', 'openai'])->send('', 'Be helpful.', $this->history());

        $this->assertSame('gemini', $result['driver']);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'openai'));
    }
}
