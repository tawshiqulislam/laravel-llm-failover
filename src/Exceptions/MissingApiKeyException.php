<?php

namespace TawshiqulIslam\LlmFailover\Exceptions;

final class MissingApiKeyException extends LlmFailoverException
{
    public static function forDriver(string $driver, string $environmentVariable): static
    {
        return new static(
            "The [{$driver}] driver has no API key configured. Set {$environmentVariable} in your .env file."
        );
    }
}
