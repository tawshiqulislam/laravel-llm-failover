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
            throw new \RuntimeException('GEMINI_API_KEY configuration is missing.');
        }

        $contents = [];

        // foreach ($conversationHistory as $message) {
        //     $role = $message['role'] === 'assistant' ? 'model' : 'user';
        //     $contents[] = [
        //         'role' => $role,
        //         'parts' => [['text' => $message['content']]],
        //     ];
        // }

        foreach ($conversationHistory as $message) {
            $role = $message['role'] === 'assistant' ? 'model' : 'user';
            $text = $message['content'] ?? '';

            // RESTORED: Collapse consecutive identical roles to satisfy Gemini's schema constraints
            if (!empty($contents) && end($contents)['role'] === $role) {
                $lastKey = array_key_last($contents);
                $contents[$lastKey]['parts'][0]['text'] .= "\n" . $text;
            } else {
                $contents[] = [
                    'role' => $role,
                    'parts' => [['text' => $text]],
                ];
            }
        }

        $url = "{$baseUrl}/{$model}:generateContent?key={$apiKey}";

        // UPDATED: Clean structure passing systemInstruction properly to Gemini v1beta/v1 endpoints
        $response = Http::withHeaders(['content-type' => 'application/json'])
            ->post($url, [
                'systemInstruction' => [
                    'parts' => [
                        ['text' => $systemPrompt]
                    ]
                ],
                'contents' => $contents,
                'generationConfig' => [
                    'maxOutputTokens' => 1000, 
                    'temperature' => 0.7
                ],
            ]);

        if ($response->failed()) {
            if (in_array($response->status(), [429, 503])) {
                return [
                    'reply' => 'The AI system is currently receiving a high volume of requests. Please try again shortly.',
                    'is_fallback' => true,
                    'error_status' => $response->status(),
                    'usage' => ['input_tokens' => 0, 'output_tokens' => 0],
                ];
            }
            throw new \RuntimeException("LLM Gateway Error: " . $response->status() . " - " . $response->body());
        }

        $data = $response->json();
        
        // Let's catch exactly where Gemini saves its response data stream
        $replyText = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';

        if (trim($replyText) === '') {
            $reason = $data['candidates'][0]['finishReason'] ?? 'UNKNOWN';
            
            if ($reason === 'STOP') {
                $replyText = "Dukkhito, ami ei bisoye kono tothyo dite parchi na. Apnake ki amader product ba service er bepare sahajya korte pari?";
            } else {
                $replyText = 'I cannot fulfill this request under our structural business query guidelines.';
            }
        }

        $usage = $data['usageMetadata'] ?? [];

        return [
            'reply' => $replyText,
            'is_fallback' => false,
            'usage' => [
                'input_tokens' => $usage['promptTokenCount'] ?? 0,
                'output_tokens' => $usage['candidatesTokenCount'] ?? 0,
            ],
        ];
    }
}