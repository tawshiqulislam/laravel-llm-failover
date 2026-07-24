<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Driver
    |--------------------------------------------------------------------------
    |
    | The driver used when no explicit driver is requested. It is also the
    | fallback chain when `failover.chain` is empty.
    |
    */

    'default' => env('LLM_DEFAULT_DRIVER', 'gemini'),

    /*
    |--------------------------------------------------------------------------
    | Failover
    |--------------------------------------------------------------------------
    |
    | When enabled, resolving LlmDriverInterface (or calling Llm::send())
    | walks the chain in order. If a provider is rate limited, overloaded,
    | unreachable, or returns an empty response, the next provider in the
    | chain is tried with its own default model. Only when every provider
    | fails is the `fallback_reply` returned with `is_fallback => true`.
    |
    | Chain example: LLM_FAILOVER_CHAIN=gemini,openai,anthropic
    |
    */

    'failover' => [
        'enabled' => (bool) env('LLM_FAILOVER_ENABLED', true),
        'chain' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('LLM_FAILOVER_CHAIN', env('LLM_DEFAULT_DRIVER', 'gemini')))
        ))),
        'fallback_reply' => env(
            'LLM_FALLBACK_REPLY',
            'Sorry, I am having trouble responding right now. Please try again shortly.'
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP Defaults
    |--------------------------------------------------------------------------
    |
    | Applied to every driver unless overridden per driver (each driver's
    | array accepts the same `timeout`, `connect_timeout`, `retries`, and
    | `retry_delay` keys). `retries` is the number of retries after the
    | initial attempt - retries of 2 means up to 3 attempts. Only network
    | errors and retryable statuses (408, 429, every 5xx) are retried.
    |
    */

    'http' => [
        'timeout' => (int) env('LLM_HTTP_TIMEOUT', 30),
        'connect_timeout' => (int) env('LLM_HTTP_CONNECT_TIMEOUT', 10),
        'retries' => (int) env('LLM_HTTP_RETRIES', 2),
        'retry_delay' => (int) env('LLM_HTTP_RETRY_DELAY', 250),
    ],

    /*
    |--------------------------------------------------------------------------
    | Logging
    |--------------------------------------------------------------------------
    |
    | Whether graceful fallbacks (rate limits, outages, empty responses)
    | are logged as warnings through the default log channel.
    |
    */

    'log_fallbacks' => (bool) env('LLM_LOG_FALLBACKS', true),

    /*
    |--------------------------------------------------------------------------
    | Drivers
    |--------------------------------------------------------------------------
    */

    'drivers' => [

        'gemini' => [
            'api_key' => env('GEMINI_API_KEY'),
            'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta/models'),
            'default_model' => env('GEMINI_DEFAULT_MODEL', 'gemini-2.5-flash'),
            'max_output_tokens' => (int) env('GEMINI_MAX_OUTPUT_TOKENS', 1000),
            // Use the literal value "null" in .env to omit this parameter.
            'temperature' => env('GEMINI_TEMPERATURE', 0.7),
        ],

        'openai' => [
            'api_key' => env('OPENAI_API_KEY'),
            'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
            'default_model' => env('OPENAI_DEFAULT_MODEL', 'gpt-4o-mini'),
            'max_output_tokens' => (int) env('OPENAI_MAX_OUTPUT_TOKENS', 1000),
            // Use the literal value "null" in .env to omit this parameter.
            'temperature' => env('OPENAI_TEMPERATURE', 0.7),
        ],

        'anthropic' => [
            'api_key' => env('ANTHROPIC_API_KEY'),
            'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com/v1'),
            'version' => env('ANTHROPIC_VERSION', '2023-06-01'),
            'default_model' => env('ANTHROPIC_DEFAULT_MODEL', 'claude-opus-4-8'),
            'max_output_tokens' => (int) env('ANTHROPIC_MAX_OUTPUT_TOKENS', 1024),
            // Claude Opus 4.7+, Sonnet 5, and Fable 5 reject sampling parameters;
            // leave ANTHROPIC_TEMPERATURE unset unless you target an older model.
            'temperature' => env('ANTHROPIC_TEMPERATURE'),
        ],

    ],
];
