<?php

namespace TawshiqulIslam\LlmFailover\Drivers;

use Illuminate\Http\Client\ConnectionException;
use TawshiqulIslam\LlmFailover\Exceptions\ProviderRequestException;

class GeminiDriver extends AbstractDriver
{
    public function name(): string
    {
        return 'gemini';
    }

    protected function apiKeyVariable(): string
    {
        return 'GEMINI_API_KEY';
    }

    public function send(string $model, string $systemPrompt, array $conversationHistory): array
    {
        $model = $this->resolveModel($model);
        $messages = $this->normalizeHistory($conversationHistory);

        $this->guardHistory($messages);

        $apiKey = $this->apiKey();

        $contents = array_map(static fn (array $message): array => [
            'role' => $message['role'] === 'assistant' ? 'model' : 'user',
            'parts' => [['text' => $message['content']]],
        ], $messages);

        $payload = [
            'contents' => $contents,
            'generationConfig' => [
                'maxOutputTokens' => (int) $this->config('max_output_tokens', 1000),
            ],
        ];

        $temperature = $this->configuredTemperature();

        if ($temperature !== null) {
            $payload['generationConfig']['temperature'] = $temperature;
        }

        if (trim($systemPrompt) !== '') {
            $payload['systemInstruction'] = [
                'parts' => [['text' => $systemPrompt]],
            ];
        }

        $baseUrl = $this->baseUrl('https://generativelanguage.googleapis.com/v1beta/models');

        try {
            // The key travels in a header rather than the query string so it
            // never lands in access logs or exception messages.
            $response = $this->request()
                ->withHeaders(['x-goog-api-key' => $apiKey])
                ->post("{$baseUrl}/{$model}:generateContent", $payload);
        } catch (ConnectionException $exception) {
            return $this->fallback(
                'Network or timeout error while calling Gemini.',
                ['exception' => $exception->getMessage()],
                $model,
            );
        }

        if ($response->failed()) {
            $status = $response->status();

            if ($this->isRetryableStatus($status)) {
                return $this->fallback(
                    'Gemini is temporarily unavailable.',
                    ['status' => $status],
                    $model,
                );
            }

            throw ProviderRequestException::make($this->name(), $status, $response->body());
        }

        $data = (array) $response->json();

        $reply = trim(collect((array) data_get($data, 'candidates.0.content.parts', []))
            ->pluck('text')
            ->filter(static fn ($text): bool => is_string($text))
            ->implode(''));

        if ($reply === '') {
            return $this->fallback(
                'Gemini returned an empty response.',
                [
                    'finish_reason' => data_get($data, 'candidates.0.finishReason'),
                    'block_reason' => data_get($data, 'promptFeedback.blockReason'),
                ],
                $model,
            );
        }

        return $this->success($reply, [
            'input_tokens' => (int) data_get($data, 'usageMetadata.promptTokenCount', 0),
            'output_tokens' => (int) data_get($data, 'usageMetadata.candidatesTokenCount', 0),
            'cached_input_tokens' => (int) data_get($data, 'usageMetadata.cachedContentTokenCount', 0),
        ], $model);
    }
}
