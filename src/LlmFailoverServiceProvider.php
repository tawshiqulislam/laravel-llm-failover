<?php

namespace TawshiqulIslam\LlmFailover;

use Illuminate\Support\ServiceProvider;
use TawshiqulIslam\LlmFailover\Contracts\LlmDriverInterface;
use TawshiqulIslam\LlmFailover\Drivers\GeminiDriver;

class LlmFailoverServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/llm-failover.php', 'llm-failover');

        // Dynamically resolve driver depending on your config settings
        $this->app->singleton(LlmDriverInterface::class, function ($app) {
            $driver = config('llm-failover.default');

            if ($driver === 'gemini') {
                return new GeminiDriver();
            }

            throw new \InvalidArgumentException("Driver [{$driver}] is not supported yet.");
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