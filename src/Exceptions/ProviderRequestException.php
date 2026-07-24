<?php

namespace TawshiqulIslam\LlmFailover\Exceptions;

final class ProviderRequestException extends LlmFailoverException
{
    public function __construct(
        string $message,
        protected string $driver = '',
        protected int $status = 0,
        protected string $responseBody = '',
    ) {
        parent::__construct($message);
    }

    public static function make(string $driver, int $status, string $responseBody): static
    {
        return new static(
            "The [{$driver}] provider rejected the request with HTTP status {$status}.",
            $driver,
            $status,
            $responseBody,
        );
    }

    public function driver(): string
    {
        return $this->driver;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function responseBody(): string
    {
        return $this->responseBody;
    }
}
