<?php

namespace TawshiqulIslam\LlmFailover\Drivers;

use Illuminate\Http\Client\ConnectionException;
use TawshiqulIslam\LlmFailover\Exceptions\ProviderRequestException;

class AnthropicDriver extends AbstractDriver
{
    public function name(): string
    {
        return 'anthropic';
    }

    protected function apiKeyVariable(): string
    {
        return 'ANTHROPIC_API_KEY';
    }

    public function send(string $model, string $systemPrompt, array $conversationHistory): array
    {
        $model = $this->resolveModel($model);
        $messages = $this->normalizeHistory($conversationHistory);

        $this->guardHistory($messages);

        $apiKey = $this->apiKey();

        // The Messages API rejects conversations that open with an assistant
        // turn, which is common for bots that greet the user first.
        if ($messages[0]['role'] !== 'user') {
            array_unshift($messages, [
                'role' => 'user',
                'content' => '[The conversation begins with the assistant message below.]',
            ]);
        }

        $payload = [
            'model' => $model,
            'max_tokens' => (int) $this->config('max_output_tokens', 1024),
            'messages' => $messages,
        ];

        if (trim($systemPrompt) !== '') {
            $payload['system'] = $systemPrompt;
        }

        // Claude Opus 4.7+, Sonnet 5, and Fable 5 reject sampling parameters,
        // so temperature is only sent when explicitly configured.
        $temperature = $this->configuredTemperature(1.0);

        if ($temperature !== null) {
            $payload['temperature'] = $temperature;
        }

        $baseUrl = $this->baseUrl('https://api.anthropic.com/v1');

        try {
            $response = $this->request()
                ->withHeaders([
                    'x-api-key' => $apiKey,
                    'anthropic-version' => (string) $this->config('version', '2023-06-01'),
                ])
                ->post("{$baseUrl}/messages", $payload);
        } catch (ConnectionException $exception) {
            return $this->fallback(
                'Network or timeout error while calling Anthropic.',
                ['exception' => $exception->getMessage()],
                $model,
            );
        }

        if ($response->failed()) {
            $status = $response->status();

            if ($this->isRetryableStatus($status)) {
                return $this->fallback(
                    'Anthropic is temporarily unavailable.',
                    ['status' => $status],
                    $model,
                );
            }

            throw ProviderRequestException::make($this->name(), $status, $response->body());
        }

        $data = (array) $response->json();

        if (data_get($data, 'stop_reason') === 'refusal') {
            return $this->fallback(
                'Anthropic declined to answer the request.',
                ['stop_details' => data_get($data, 'stop_details')],
                $model,
            );
        }

        // Content is a list of typed blocks; thinking blocks may precede the
        // text blocks, so only text blocks are collected.
        $reply = trim(collect((array) data_get($data, 'content', []))
            ->filter(static fn ($block): bool => is_array($block) && ($block['type'] ?? null) === 'text')
            ->pluck('text')
            ->filter(static fn ($text): bool => is_string($text))
            ->implode(''));

        if ($reply === '') {
            return $this->fallback(
                'Anthropic returned an empty response.',
                ['stop_reason' => data_get($data, 'stop_reason')],
                $model,
            );
        }

        return $this->success($reply, [
            'input_tokens' => (int) data_get($data, 'usage.input_tokens', 0),
            'output_tokens' => (int) data_get($data, 'usage.output_tokens', 0),
            'cached_input_tokens' => (int) data_get($data, 'usage.cache_read_input_tokens', 0),
        ], $model);
    }
}
