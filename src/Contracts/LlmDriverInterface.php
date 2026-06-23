<?php

namespace TawshiqulIslam\LlmFailover\Contracts;

interface LlmDriverInterface
{
    public function send(string $model, string $systemPrompt, array $conversationHistory): array;
}