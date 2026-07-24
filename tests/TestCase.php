<?php

namespace TawshiqulIslam\LlmFailover\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use TawshiqulIslam\LlmFailover\Contracts\LlmDriverInterface;
use TawshiqulIslam\LlmFailover\LlmFailoverServiceProvider;
use TawshiqulIslam\LlmFailover\LlmManager;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [LlmFailoverServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return [
            'Llm' => \TawshiqulIslam\LlmFailover\Facades\Llm::class,
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('llm-failover.http.retry_delay', 0);
        config()->set('llm-failover.drivers.gemini.api_key', 'test-gemini-key');
        config()->set('llm-failover.drivers.openai.api_key', 'test-openai-key');
        config()->set('llm-failover.drivers.anthropic.api_key', 'test-anthropic-key');
    }

    protected function manager(): LlmManager
    {
        return $this->app->make(LlmManager::class);
    }

    protected function driver(string $name): LlmDriverInterface
    {
        return $this->manager()->driver($name);
    }

    /**
     * @return array<int, array{role: string, content: string}>
     */
    protected function history(): array
    {
        return [
            ['role' => 'user', 'content' => 'Hello!'],
        ];
    }
}
