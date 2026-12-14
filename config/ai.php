<?php

$pricing = json_decode((string) env('OPENAI_PRICING', '{}'), true);

return [
    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'base_url' => rtrim((string) env('OPENAI_BASE_URL', 'https://api.openai.com/v1'), '/'),
        'model' => env('OPENAI_MODEL'),
        'timeout' => (int) env('OPENAI_TIMEOUT', 90),
        'pricing' => is_array($pricing) ? $pricing : [],
    ],
    'recent_messages' => (int) env('AI_CONTEXT_RECENT_MESSAGES', 12),
    'summarize_after_messages' => (int) env('AI_CONTEXT_SUMMARIZE_AFTER_MESSAGES', 20),
    'document_chunk_characters' => (int) env('AI_DOCUMENT_CHUNK_CHARACTERS', 12000),
    'max_attachment_bytes' => (int) env('AI_MAX_ATTACHMENT_BYTES', 10 * 1024 * 1024),
];
