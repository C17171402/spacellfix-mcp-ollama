<?php

return [
    'ollama' => [
        'base_url' => env('OLLAMA_BASE_URL', 'http://127.0.0.1:11434'),
        'model' => env('OLLAMA_MODEL', 'qwen2.5:7b'),
        'num_ctx' => (int) env('OLLAMA_NUM_CTX', 3072),
        'timeout' => (int) env('OLLAMA_TIMEOUT', 180),
        'max_tool_rounds' => (int) env('OLLAMA_MAX_TOOL_ROUNDS', 4),
        'think' => filter_var(env('OLLAMA_THINK', false), FILTER_VALIDATE_BOOLEAN),
    ],
];
