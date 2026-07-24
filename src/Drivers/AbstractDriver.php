<?php

namespace TawshiqulIslam\LlmFailover\Drivers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;
use TawshiqulIslam\LlmFailover\Contracts\LlmDriverInterface;
use TawshiqulIslam\LlmFailover\Exceptions\MissingApiKeyException;

abstract class AbstractDriver implements LlmDriverInterface
{
    /**
     * Non-5xx statuses worth retrying and failing over on. 529 is
     * Anthropic's "overloaded" status.
     *
     * @var int[]
     */
    protected const RETRYABLE_STATUSES = [408, 429, 529];

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(protected array $config = [])
    {
    }

    /**
     * The driver's registered name, e.g. "gemini".
     */
    abstract public function name(): string;

    /**
     * The environment variable that holds the API key, used in error messages.
     */
    abstract protected function apiKeyVariable(): string;

    public function defaultModel(): string
    {
        return (string) $this->config('default_model', '');
    }

    protected function config(string $key, mixed $default = null): mixed
    {
        return $this->config[$key] ?? $default;
    }

    protected function apiKey(): string
    {
        $key = trim((string) $this->config('api_key', ''));

        if ($key === '') {
            throw MissingApiKeyException::forDriver($this->name(), $this->apiKeyVariable());
        }

        return $key;
    }

    protected function baseUrl(string $default): string
    {
        return rtrim((string) $this->config('base_url', $default), '/');
    }

    protected function resolveModel(string $model): string
    {
        $model = trim($model);

        return $model !== '' ? $model : $this->defaultModel();
    }

    /**
     * Normalize history into alternating user/assistant messages. Blank
     * messages are dropped and consecutive same-role messages merged, which
     * providers with strict message schemas (Gemini, Anthropic) require.
     *
     * @param  array<int, mixed>  $conversationHistory
     * @return array<int, array{role: string, content: string}>
     */
    protected function normalizeHistory(array $conversationHistory): array
    {
        $messages = [];

        foreach ($conversationHistory as $index => $message) {
            if (! is_array($message)) {
                throw new InvalidArgumentException(
                    "Conversation message at index [{$index}] must be an array with role and content keys."
                );
            }

            $role = $this->normalizeRole((string) ($message['role'] ?? 'user'));
            $content = trim((string) ($message['content'] ?? ''));

            if ($content === '') {
                continue;
            }

            $lastIndex = array_key_last($messages);

            if ($lastIndex !== null && $messages[$lastIndex]['role'] === $role) {
                $messages[$lastIndex]['content'] .= "\n".$content;
            } else {
                $messages[] = ['role' => $role, 'content' => $content];
            }
        }

        return $messages;
    }

    protected function normalizeRole(string $role): string
    {
        return in_array(strtolower($role), ['assistant', 'model', 'ai', 'bot'], true)
            ? 'assistant'
            : 'user';
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     */
    protected function guardHistory(array $messages): void
    {
        if ($messages === []) {
            throw new InvalidArgumentException(
                'Conversation history must contain at least one message with non-empty content.'
            );
        }
    }

    /**
     * A request preconfigured with timeouts and retries. `throw: false`
     * ensures a still-failing response is returned after retries so its
     * status can be inspected, instead of surfacing as an exception.
     */
    protected function request(): PendingRequest
    {
        return Http::acceptJson()
            ->asJson()
            ->connectTimeout((int) $this->config('connect_timeout', 10))
            ->timeout((int) $this->config('timeout', 30))
            ->retry(
                max(1, (int) $this->config('retries', 2) + 1),
                max(0, (int) $this->config('retry_delay', 250)),
                fn (Throwable $exception): bool => $this->shouldRetry($exception),
                false,
            );
    }

    protected function shouldRetry(Throwable $exception): bool
    {
        if ($exception instanceof RequestException) {
            return $this->isRetryableStatus($exception->response->status());
        }

        return $exception instanceof ConnectionException;
    }

    protected function isRetryableStatus(int $status): bool
    {
        return in_array($status, static::RETRYABLE_STATUSES, true)
            || ($status >= 500 && $status <= 599);
    }

    protected function configuredTemperature(float $maximum = 2.0): ?float
    {
        $temperature = $this->config('temperature');

        if ($temperature === null || $temperature === '') {
            return null;
        }

        return min($maximum, max(0.0, (float) $temperature));
    }

    /**
     * @param  array{input_tokens?: int, output_tokens?: int, cached_input_tokens?: int}  $usage
     * @return array{
     *     reply: string,
     *     is_fallback: false,
     *     error: null,
     *     usage: array{input_tokens: int, output_tokens: int, cached_input_tokens: int},
     *     model: string,
     *     driver: string
     * }
     */
    protected function success(string $reply, array $usage, string $model): array
    {
        return [
            'reply' => $reply,
            'is_fallback' => false,
            'error' => null,
            'usage' => [
                'input_tokens' => (int) ($usage['input_tokens'] ?? 0),
                'output_tokens' => (int) ($usage['output_tokens'] ?? 0),
                'cached_input_tokens' => (int) ($usage['cached_input_tokens'] ?? 0),
            ],
            'model' => $model,
            'driver' => $this->name(),
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array{
     *     reply: string,
     *     is_fallback: true,
     *     error: string,
     *     usage: array{input_tokens: int, output_tokens: int, cached_input_tokens: int},
     *     model: string,
     *     driver: string
     * }
     */
    protected function fallback(string $message, array $context = [], ?string $model = null): array
    {
        if ($this->config('log_fallbacks', true)) {
            Log::warning("[llm-failover] {$this->name()}: {$message}", $context);
        }

        return [
            'reply' => (string) $this->config(
                'fallback_reply',
                'Sorry, I am having trouble responding right now. Please try again shortly.'
            ),
            'is_fallback' => true,
            'error' => $message,
            'usage' => [
                'input_tokens' => 0,
                'output_tokens' => 0,
                'cached_input_tokens' => 0,
            ],
            'model' => $model ?? $this->defaultModel(),
            'driver' => $this->name(),
        ];
    }
}
