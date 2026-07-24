<?php

namespace TawshiqulIslam\LlmFailover;

use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;
use TawshiqulIslam\LlmFailover\Contracts\LlmDriverInterface;

/**
 * Walks the configured provider chain in order, returning the first
 * successful response. A provider that is rate limited, overloaded,
 * unreachable, misconfigured, or returns an empty reply is skipped in
 * favor of the next provider in the chain.
 */
class FailoverGateway implements LlmDriverInterface
{
    /**
     * @param  array{
     *     enabled?: bool,
     *     chain?: array<int, mixed>,
     *     fallback_reply?: string,
     *     log_fallbacks?: bool
     * }  $config
     */
    public function __construct(
        protected LlmManager $manager,
        protected array $config = [],
    ) {
    }

    public function send(string $model, string $systemPrompt, array $conversationHistory): array
    {
        $errors = [];
        $lastFallback = null;

        foreach ($this->chain() as $index => $name) {
            try {
                $driver = $this->manager->driver($name);

                // Only the first driver receives the caller's model; the rest
                // belong to other providers, so they use their own defaults.
                $result = $driver->send($index === 0 ? $model : '', $systemPrompt, $conversationHistory);
            } catch (InvalidArgumentException $exception) {
                // A caller error (empty history, unknown driver name) is the
                // same for every provider - surface it instead of walking on.
                throw $exception;
            } catch (Throwable $exception) {
                $errors[$name] = $exception->getMessage();
                $this->log("Driver [{$name}] failed during failover.", ['exception' => $exception->getMessage()]);

                continue;
            }

            if (! $result['is_fallback']) {
                return $result;
            }

            $errors[$name] = (string) ($result['error'] ?? 'Unknown provider failure.');
            $lastFallback = $result;
        }

        return $this->exhausted($errors, $lastFallback);
    }

    /**
     * The provider chain, falling back to the default driver when empty.
     *
     * @return string[]
     */
    public function chain(): array
    {
        $chain = array_values(array_filter(array_map(
            static fn ($driver): string => strtolower(trim((string) $driver)),
            (array) ($this->config['chain'] ?? []),
        )));

        $chain = array_values(array_unique($chain));

        return $chain !== [] ? $chain : [strtolower(trim($this->manager->getDefaultDriver()))];
    }

    /**
     * @param  array<string, string>  $errors
     * @param  array{
     *     reply: string,
     *     is_fallback: bool,
     *     error: string|null,
     *     usage: array{input_tokens: int, output_tokens: int, cached_input_tokens: int},
     *     model: string,
     *     driver: string|null
     * }|null  $lastFallback
     * @return array{
     *     reply: string,
     *     is_fallback: true,
     *     error: string,
     *     usage: array{input_tokens: int, output_tokens: int, cached_input_tokens: int},
     *     model: string,
     *     driver: null
     * }
     */
    protected function exhausted(array $errors, ?array $lastFallback): array
    {
        $message = 'All providers in the failover chain failed. '.implode('; ', array_map(
            static fn (string $name, string $error): string => "{$name}: {$error}",
            array_keys($errors),
            array_values($errors),
        ));

        $this->log($message);

        return [
            'reply' => (string) ($this->config['fallback_reply']
                ?? 'Sorry, I am having trouble responding right now. Please try again shortly.'),
            'is_fallback' => true,
            'error' => $message,
            'usage' => [
                'input_tokens' => 0,
                'output_tokens' => 0,
                'cached_input_tokens' => 0,
            ],
            'model' => (string) ($lastFallback['model'] ?? ''),
            'driver' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     */
    protected function log(string $message, array $context = []): void
    {
        if ($this->config['log_fallbacks'] ?? true) {
            Log::warning('[llm-failover] '.$message, $context);
        }
    }
}
