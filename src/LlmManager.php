<?php

namespace TawshiqulIslam\LlmFailover;

use Illuminate\Support\Manager;
use InvalidArgumentException;
use TawshiqulIslam\LlmFailover\Contracts\LlmDriverInterface;
use TawshiqulIslam\LlmFailover\Drivers\AnthropicDriver;
use TawshiqulIslam\LlmFailover\Drivers\GeminiDriver;
use TawshiqulIslam\LlmFailover\Drivers\OpenAiDriver;
use TawshiqulIslam\LlmFailover\Exceptions\UnsupportedDriverException;

/**
 * @method LlmDriverInterface driver(string|null $driver = null)
 */
class LlmManager extends Manager implements LlmDriverInterface
{
    public function getDefaultDriver(): string
    {
        return (string) $this->config->get('llm-failover.default', 'gemini');
    }

    /**
     * Send through the resilient entry point: the failover gateway when
     * failover is enabled, otherwise the default driver.
     */
    public function send(string $model, string $systemPrompt, array $conversationHistory): array
    {
        return $this->container->make(LlmDriverInterface::class)
            ->send($model, $systemPrompt, $conversationHistory);
    }

    protected function createGeminiDriver(): GeminiDriver
    {
        return new GeminiDriver($this->driverConfig('gemini'));
    }

    protected function createOpenaiDriver(): OpenAiDriver
    {
        return new OpenAiDriver($this->driverConfig('openai'));
    }

    protected function createAnthropicDriver(): AnthropicDriver
    {
        return new AnthropicDriver($this->driverConfig('anthropic'));
    }

    /**
     * Per-driver config with the shared HTTP defaults and fallback settings
     * merged in. Driver-specific keys win over the shared defaults.
     *
     * @return array<string, mixed>
     */
    public function driverConfig(string $name): array
    {
        return array_merge(
            (array) $this->config->get('llm-failover.http', []),
            [
                'fallback_reply' => $this->config->get('llm-failover.failover.fallback_reply'),
                'log_fallbacks' => $this->config->get('llm-failover.log_fallbacks', true),
            ],
            (array) $this->config->get("llm-failover.drivers.{$name}", []),
        );
    }

    protected function createDriver($driver)
    {
        try {
            return parent::createDriver($driver);
        } catch (UnsupportedDriverException $exception) {
            throw $exception;
        } catch (InvalidArgumentException $exception) {
            throw new UnsupportedDriverException(
                "LLM driver [{$driver}] is not supported. Add it to config/llm-failover.php or register it with Llm::extend().",
                previous: $exception,
            );
        }
    }
}
