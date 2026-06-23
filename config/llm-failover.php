<?php

return [
    // Default driver to handle requests if not specified
    'default' => env('LLM_DEFAULT_DRIVER', 'gemini'),

    'drivers' => [
        'gemini' => [
            'api_key' => env('GEMINI_API_KEY'),
            'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta/models'),
            'default_model' => env('GEMINI_DEFAULT_MODEL', 'gemini-2.5-flash'),
        ],
        
        // Open architecture ready for future drivers:
        'openai' => [
            'api_key' => env('OPENAI_API_KEY'),
        ],
        // other ai drivers
    ],
];