<?php

return [
    'llm' => [
        // Which laravel/ai provider to use (see config/ai.php). Gemini by default.
        'provider' => env('AVCO_LLM_PROVIDER', 'gemini'),
        'text_model' => env('AVCO_TEXT_MODEL'),          // null = provider default
        'embedding_model' => env('AVCO_EMBEDDING_MODEL'), // null = provider default
        'embedding_dimensions' => 768,                   // must match the vector(768) column
        'timeout' => (int) env('AVCO_LLM_TIMEOUT', 60),
        // Force rule-checks-only mode even when a key is present (tests, demos without network).
        'offline' => (bool) env('AVCO_AI_OFFLINE', false),
        // Seconds to wait between seeded applications when AI is live (free API tiers are rate-limited).
        'seed_pause' => (int) env('AVCO_SEED_PAUSE', 0),
    ],

    'regulations' => [
        'source' => 'LN95-2018',
        'pdf' => storage_path('app/regulations/kcaa-ln95-2018-personnel-licensing.pdf'),
    ],

    // Service level: days an application may wait before it is overdue.
    'sla_days' => 10,

    // Show the demo account hint on the login page.
    'show_demo_logins' => (bool) env('AVCO_SHOW_DEMO_LOGINS', true),

    // When false, new accounts are marked verified immediately (MAIL_MAILER=log in production).
    'require_email_verification' => (bool) env('AVCO_REQUIRE_EMAIL_VERIFICATION', false),
];
