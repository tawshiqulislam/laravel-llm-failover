<?php

namespace TawshiqulIslam\LlmFailover\Drivers;

use Illuminate\Http\Client\ConnectionException;
use TawshiqulIslam\LlmFailover\Exceptions\ProviderRequestException;

class OpenAiDriver extends AbstractDriver
{
    public function name(): string
    {
        return 'openai';
    }

    protected function apiKeyVariable(): string
    {
        return 'OPENAI_API_KEY';
    }

    public function send(string $model, string $systemPrompt, array $conversationHistory): array
    {
        $model = $this->resolveModel($model);
        $history = $this->normalizeHistory($conversationHistory);

        $this->guardHistory($history);

        $apiKey = $this->apiKey();

        $messages = [];

        if (trim($systemPrompt) !== '') {
            $messages[] = ['role' => 'system', 'content' => $systemPrompt];
        }

        $messages = array_merge($messages, $history);

        $payload = [
            'model' => $model,
            'messages' => $messages,
            'max_completion_tokens' => (int) $this->config('max_output_tokens', 1000),
        ];

        $temperature = $this->configuredTemperature();

        if ($temperature !== null) {
            $payload['temperature'] = $temperature;
        }

        $baseUrl = $this->baseUrl('https://api.openai.com/v1');

        try {
            $response = $this->request()
                ->withToken($apiKey)
                ->post("{$baseUrl}/chat/completions", $payload);
        } catch (ConnectionException $exception) {
            return $this->fallback(
                'Network or timeout error while calling OpenAI.',
                ['exception' => $exception->getMessage()],
                $model,
            );
        }

        if ($response->failed()) {
            $status = $response->status();

            if ($this->isRetryableStatus($status)) {
                return $this->fallback(
                    'OpenAI is temporarily unavailable.',
                    ['status' => $status],
                    $model,
                );
            }

            throw ProviderRequestException::make($this->name(), $status, $response->body());
        }

        $data = (array) $response->json();

        if (trim((string) data_get($data, 'choices.0.message.refusal', '')) !== '') {
            return $this->fallback(
                'OpenAI declined to answer the request.',
                ['finish_reason' => data_get($data, 'choices.0.finish_reason')],
                $model,
            );
        }

        $reply = trim((string) data_get($data, 'choices.0.message.content', ''));

        if ($reply === '') {
            return $this->fallback(
                'OpenAI returned an empty response.',
                ['finish_reason' => data_get($data, 'choices.0.finish_reason')],
                $model,
            );
        }

        return $this->success($reply, [
            'input_tokens' => (int) data_get($data, 'usage.prompt_tokens', 0),
            'output_tokens' => (int) data_get($data, 'usage.completion_tokens', 0),
            'cached_input_tokens' => (int) data_get($data, 'usage.prompt_tokens_details.cached_tokens', 0),
        ], $model);
    }
}
