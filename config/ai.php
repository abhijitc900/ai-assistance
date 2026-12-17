<?php

return [

    /*
    |--------------------------------------------------------------------------
    | LLM Driver
    |--------------------------------------------------------------------------
    |
    | Which provider backs the admin chatbot. "gemini" is the primary target;
    | "ollama" forces the local model. When the driver is "gemini" but no API
    | key is configured, the application transparently degrades to Ollama so
    | the panel stays usable offline.
    |
    */

    'driver' => env('LLM_DRIVER', 'gemini'),

    'fallback_to_ollama' => env('AI_FALLBACK_TO_OLLAMA', true),

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 60),
    ],

    'ollama' => [
        'base_url' => env('OLLAMA_BASE_URL', 'http://127.0.0.1:11434'),
        'model' => env('OLLAMA_MODEL', 'gemma4'),
        'timeout' => (int) env('OLLAMA_TIMEOUT', 120),
    ],

    /*
    |--------------------------------------------------------------------------
    | Agent Loop
    |--------------------------------------------------------------------------
    |
    | tool_call_limit caps how many sequential function calls the model may make
    | within a single user turn. It stops a confused model from looping forever.
    |
    */

    'max_tool_iterations' => (int) env('AI_MAX_TOOL_ITERATIONS', 8),

    'max_history_messages' => (int) env('AI_MAX_HISTORY_MESSAGES', 40),

    'temperature' => (float) env('AI_TEMPERATURE', 0.2),

];
