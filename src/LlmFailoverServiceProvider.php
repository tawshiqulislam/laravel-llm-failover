<?php

namespace TawshiqulIslam\LlmFailover;

use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use TawshiqulIslam\LlmFailover\Contracts\LlmDriverInterface;
use TawshiqulIslam\LlmFailover\Drivers\GeminiDriver;

class LlmFailoverServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/llm-failover.php', 'llm-failover');

        $this->app->singleton(LlmDriverInterface::class, function ($app) {
            $driver = config('llm-failover.default', 'gemini');

            return match ($driver) {
                'gemini' => $app->make(GeminiDriver::class),
                default => throw new InvalidArgumentException("Driver [{$driver}] is not supported yet."),
            };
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