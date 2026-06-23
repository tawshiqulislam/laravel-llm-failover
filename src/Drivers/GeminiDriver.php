<?php

namespace TawshiqulIslam\LlmFailover\Drivers;

use TawshiqulIslam\LlmFailover\Contracts\LlmDriverInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class GeminiDriver implements LlmDriverInterface
{
    public function send(string $model, string $systemPrompt, array $conversationHistory): array
    {
        $apiKey = config('llm-failover.drivers.gemini.api_key');
        $baseUrl = config('llm-failover.drivers.gemini.base_url');

        if (blank($apiKey)) {
            throw new RuntimeException('GEMINI_API_KEY configuration is missing.');
        }

        $contents = [];
        foreach ($conversationHistory as $message) {
            $role = ($message['role'] ?? 'user') === 'assistant' ? 'model' : 'user';
            $text = (string) ($message['content'] ?? '');

            if ($text === '') {
                continue;
            }

            if (!empty($contents) && $contents[array_key_last($contents)]['role'] === $role) {
                $contents[array_key_last($contents)]['parts'][0]['text'] .= "\n" . $text;
            } else {
                $contents[] = [
                    'role' => $role,
                    'parts' => [['text' => $text]],
                ];
            }
        }

        $url = "{$baseUrl}/{$model}:generateContent?key={$apiKey}";

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->retry(2, 250)
                ->timeout(30)
                ->post($url, [
                    'systemInstruction' => [
                        'parts' => [['text' => $systemPrompt]],
                    ],
                    'contents' => $contents,
                    'generationConfig' => [
                        'maxOutputTokens' => (int) config('llm-failover.drivers.gemini.max_output_tokens', 1000),
                        'temperature' => (float) config('llm-failover.drivers.gemini.temperature', 0.7),
                    ],
                ]);
        } catch (\Throwable $e) {
            return $this->fallback(
                'Network or timeout error while calling Gemini.',
                ['exception' => $e->getMessage()]
            );
        }

        if ($response->failed()) {
            $status = $response->status();

            if (in_array($status, [429, 503], true)) {
                return $this->fallback(
                    'Gemini is temporarily overloaded.',
                    ['status' => $status, 'body' => $response->body()]
                );
            }

            throw new RuntimeException("Gemini API request failed: {$status} {$response->body()}");
        }

        $data = $response->json();
        $replyText = data_get($data, 'candidates.0.content.parts.0.text', '');

        if (trim((string) $replyText) === '') {
            return $this->fallback(
                'Gemini returned an empty response.',
                ['data' => $data]
            );
        }

        $usage = $data['usageMetadata'] ?? [];

        return [
            'reply' => $replyText,
            'is_fallback' => false,
            'error' => null,
            'usage' => [
                'input_tokens' => (int) ($usage['promptTokenCount'] ?? 0),
                'output_tokens' => (int) ($usage['candidatesTokenCount'] ?? 0),
                'cached_input_tokens' => 0,
            ],
            'model' => $model,
        ];
    }

    private function fallback(string $message, array $context = []): array
    {
        Log::warning($message, $context);

        return [
            'reply' => 'Sorry, I am having trouble responding right now. Please try again shortly.',
            'is_fallback' => true,
            'error' => $message,
            'usage' => [
                'input_tokens' => 0,
                'output_tokens' => 0,
                'cached_input_tokens' => 0,
            ],
            'model' => config('llm-failover.drivers.gemini.default_model', 'gemini-2.5-flash'),
        ];
    }
}