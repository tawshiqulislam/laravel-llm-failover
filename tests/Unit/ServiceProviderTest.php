<?php

namespace TawshiqulIslam\LlmFailover\Tests\Unit;

use Illuminate\Support\ServiceProvider;
use TawshiqulIslam\LlmFailover\Contracts\LlmDriverInterface;
use TawshiqulIslam\LlmFailover\Drivers\GeminiDriver;
use TawshiqulIslam\LlmFailover\FailoverGateway;
use TawshiqulIslam\LlmFailover\LlmFailoverServiceProvider;
use TawshiqulIslam\LlmFailover\LlmManager;
use TawshiqulIslam\LlmFailover\Tests\TestCase;

class ServiceProviderTest extends TestCase
{
    public function test_the_interface_resolves_to_the_failover_gateway_by_default(): void
    {
        $this->assertInstanceOf(FailoverGateway::class, $this->app->make(LlmDriverInterface::class));
    }

    public function test_the_interface_resolves_to_the_default_driver_when_failover_is_disabled(): void
    {
        config()->set('llm-failover.failover.enabled', false);

        $this->assertInstanceOf(GeminiDriver::class, $this->app->make(LlmDriverInterface::class));
    }

    public function test_the_manager_is_a_singleton_with_a_container_alias(): void
    {
        $this->assertSame(
            $this->app->make(LlmManager::class),
            $this->app->make('llm-failover'),
        );
    }

    public function test_the_configuration_is_merged(): void
    {
        $this->assertSame('gemini', config('llm-failover.default'));
        $this->assertTrue(config('llm-failover.failover.enabled'));
        $this->assertIsArray(config('llm-failover.failover.chain'));
        $this->assertArrayHasKey('gemini', config('llm-failover.drivers'));
        $this->assertArrayHasKey('openai', config('llm-failover.drivers'));
        $this->assertArrayHasKey('anthropic', config('llm-failover.drivers'));
    }

    public function test_the_configuration_is_publishable(): void
    {
        $paths = ServiceProvider::pathsToPublish(LlmFailoverServiceProvider::class, 'llm-failover-config');

        $this->assertNotEmpty($paths);
        $this->assertStringEndsWith('llm-failover.php', array_values($paths)[0]);
    }

    public function test_shared_http_defaults_merge_into_driver_config_with_driver_keys_winning(): void
    {
        config()->set('llm-failover.http.timeout', 45);
        config()->set('llm-failover.drivers.gemini.timeout', 5);

        $manager = $this->manager();

        $this->assertSame(5, $manager->driverConfig('gemini')['timeout']);
        $this->assertSame(45, $manager->driverConfig('openai')['timeout']);
        $this->assertSame(
            config('llm-failover.failover.fallback_reply'),
            $manager->driverConfig('gemini')['fallback_reply'],
        );
    }
}
