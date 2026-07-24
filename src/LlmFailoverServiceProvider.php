<?php

namespace TawshiqulIslam\LlmFailover;

use Illuminate\Support\ServiceProvider;
use TawshiqulIslam\LlmFailover\Contracts\LlmDriverInterface;

class LlmFailoverServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/llm-failover.php', 'llm-failover');

        $this->app->singleton(LlmManager::class, static fn ($app) => new LlmManager($app));
        $this->app->alias(LlmManager::class, 'llm-failover');

        $this->app->singleton(FailoverGateway::class, static function ($app) {
            $config = (array) $app['config']->get('llm-failover.failover', []);
            $config['log_fallbacks'] = (bool) $app['config']->get('llm-failover.log_fallbacks', true);

            return new FailoverGateway($app->make(LlmManager::class), $config);
        });

        $this->app->singleton(LlmDriverInterface::class, static function ($app) {
            if ((bool) $app['config']->get('llm-failover.failover.enabled', true)) {
                return $app->make(FailoverGateway::class);
            }

            return $app->make(LlmManager::class)->driver();
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/llm-failover.php' => config_path('llm-failover.php'),
            ], 'llm-failover-config');
        }
    }
}
