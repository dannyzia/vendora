<?php

return [
    // AI Configuration - Legacy (for form generation)
    'ai' => [
        'provider' => env('RFQ_AI_PROVIDER', 'gemini'), // gemini, openrouter
        'gemini_api_key' => env('GEMINI_API_KEY'),
        'openrouter_api_key' => env('OPENROUTER_API_KEY'),
        'gemini_model' => env('GEMINI_MODEL', 'gemini-pro'),
        'openrouter_model' => env('OPENROUTER_MODEL', 'google/gemini-pro'),
    ],

    // Smart AI Import Settings
    'ai_enabled' => env('AI_ENABLED', true),
    'openrouter_api_key' => env('OPENROUTER_API_KEY', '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'),
    'gemini_api_key' => env('GEMINI_API_KEY', 'AIzaSyB17yMkKbfcdiNUDtbHLj4R6liG7rhl3fM'),
    
    // AI Model Selection
    'ai_primary_model' => env('AI_PRIMARY_MODEL', 'tngtech/deepseek-r1t2-chimera:free'),
    'ai_large_files_model' => env('AI_LARGE_FILES_MODEL', 'google/gemini-2.0-flash-exp:free'),
    'ai_fallback_model' => env('AI_FALLBACK_MODEL', 'amazon/nova-2-lite:free'),
    
    // AI Performance Settings
    'ai_max_rows' => env('AI_MAX_ROWS_PER_REQUEST', 150),
    'ai_timeout' => env('AI_TIMEOUT_SECONDS', 45),
    'ai_min_confidence' => env('AI_MIN_CONFIDENCE', 0.7),
    'ai_large_file_threshold' => env('AI_LARGE_FILE_THRESHOLD', 150),

    // RFQ Settings
    'default_validity_days' => 30,
    'max_file_size_mb' => 10,
    'allowed_file_types' => ['xlsx', 'xls', 'csv'],
    
    // Quote Settings
    'min_quotes_to_compare' => 2,
    'auto_close_after_days' => 14,
    
    // Vendor Settings
    'notify_matching_vendors' => true,
    'max_vendors_per_rfq' => 20,
    
    // Commission
    'platform_commission' => 5, // percentage on successful orders from RFQ
];
