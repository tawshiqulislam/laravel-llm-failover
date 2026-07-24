<?php

namespace TawshiqulIslam\LlmFailover\Contracts;

interface LlmDriverInterface
{
    /**
     * Send a chat conversation to the provider and return a normalized response.
     *
     * @param  string  $model  Provider model name. Pass an empty string to use the driver's configured default model.
     * @param  string  $systemPrompt  System instructions. May be an empty string.
     * @param  array<int, array{role: string, content: string}>  $conversationHistory  Messages in chronological order.
     * @return array{
     *     reply: string,
     *     is_fallback: bool,
     *     error: string|null,
     *     usage: array{input_tokens: int, output_tokens: int, cached_input_tokens: int},
     *     model: string,
     *     driver: string|null
     * }
     *
     * @throws \InvalidArgumentException When the conversation history contains no usable messages.
     * @throws \TawshiqulIslam\LlmFailover\Exceptions\MissingApiKeyException When the driver's API key is not configured.
     * @throws \TawshiqulIslam\LlmFailover\Exceptions\ProviderRequestException When the provider rejects the request with a non-retryable error.
     */
    public function send(string $model, string $systemPrompt, array $conversationHistory): array;
}
