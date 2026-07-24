<?php

namespace TawshiqulIslam\LlmFailover\Facades;

use Illuminate\Support\Facades\Facade;
use TawshiqulIslam\LlmFailover\LlmManager;

/**
 * @method static array{
 *     reply: string,
 *     is_fallback: bool,
 *     error: string|null,
 *     usage: array{input_tokens: int, output_tokens: int, cached_input_tokens: int},
 *     model: string,
 *     driver: string|null
 * } send(string $model, string $systemPrompt, array<int, array{role: string, content: string}> $conversationHistory)
 * @method static \TawshiqulIslam\LlmFailover\Contracts\LlmDriverInterface driver(string|null $driver = null)
 * @method static \TawshiqulIslam\LlmFailover\LlmManager extend(string $driver, \Closure $callback)
 * @method static string getDefaultDriver()
 *
 * @see \TawshiqulIslam\LlmFailover\LlmManager
 */
class Llm extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return LlmManager::class;
    }
}
