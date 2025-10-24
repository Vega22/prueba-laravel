<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Payment Gateway Configuration
    |--------------------------------------------------------------------------
    |
    | This file contains the configuration for payment gateways
    | used in the application.
    |
    */

    'default_currency' => env('PAYMENT_DEFAULT_CURRENCY', 'USD'),

    'gateways' => [
        'easy_money' => [
            'url' => env('EASY_MONEY_URL', 'http://easy-money:3001'),
            'timeout' => env('EASY_MONEY_TIMEOUT', 30),
            'retry_attempts' => env('EASY_MONEY_RETRY_ATTEMPTS', 3),
            'supports_decimals' => false,
            'supported_currencies' => ['USD', 'EUR'],
            'webhook_secret' => env('EASY_MONEY_WEBHOOK_SECRET', 'easy-money-secret-key'),
            'allowed_ips' => explode(',', env('EASY_MONEY_ALLOWED_IPS', '127.0.0.1,::1')),
        ],

        'super_walletz' => [
            'url' => env('SUPER_WALLETZ_URL', 'http://super-walletz:3002'),
            'timeout' => env('SUPER_WALLETZ_TIMEOUT', 30),
            'retry_attempts' => env('SUPER_WALLETZ_RETRY_ATTEMPTS', 3),
            'supports_decimals' => true,
            'supported_currencies' => ['USD', 'EUR', 'GBP'],
            'webhook_secret' => env('SUPER_WALLETZ_WEBHOOK_SECRET', 'super-walletz-secret-key'),
            'allowed_ips' => explode(',', env('SUPER_WALLETZ_ALLOWED_IPS', '127.0.0.1,::1')),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Transaction Settings
    |--------------------------------------------------------------------------
    */

    'transaction' => [
        'default_status' => 'pending',
        'timeout_minutes' => env('TRANSACTION_TIMEOUT_MINUTES', 30),
        'max_retry_attempts' => env('TRANSACTION_MAX_RETRY_ATTEMPTS', 3),
        'max_retry_age_hours' => env('TRANSACTION_MAX_RETRY_AGE_HOURS', 24),
    ],

    /*
    |--------------------------------------------------------------------------
    | Job and Queue Settings
    |--------------------------------------------------------------------------
    */

    'jobs' => [
        'payment_queue' => env('PAYMENT_QUEUE_NAME', 'payments'),
        'webhook_queue' => env('WEBHOOK_QUEUE_NAME', 'webhooks'),
        'retry_queue' => env('RETRY_QUEUE_NAME', 'retries'),
        'default_delay' => env('JOB_DEFAULT_DELAY', 0),
        'max_attempts' => [
            'payment' => env('PAYMENT_JOB_MAX_ATTEMPTS', 3),
            'webhook' => env('WEBHOOK_JOB_MAX_ATTEMPTS', 5),
            'retry' => env('RETRY_JOB_MAX_ATTEMPTS', 2),
        ],
        'timeout' => [
            'payment' => env('PAYMENT_JOB_TIMEOUT', 120),
            'webhook' => env('WEBHOOK_JOB_TIMEOUT', 60),
            'retry' => env('RETRY_JOB_TIMEOUT', 120),
        ],
        'backoff' => [
            'payment' => [30, 60, 120], // seconds
            'webhook' => [10, 30, 60, 120, 300], // seconds
            'retry' => [120, 300], // seconds
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhook Settings
    |--------------------------------------------------------------------------
    */

    'webhooks' => [
        'max_retry_attempts' => env('WEBHOOK_MAX_RETRY_ATTEMPTS', 5),
        'retry_delay_seconds' => env('WEBHOOK_RETRY_DELAY_SECONDS', 60),
        'signature_tolerance_seconds' => env('WEBHOOK_SIGNATURE_TOLERANCE_SECONDS', 300),
    ],

    /*
    |--------------------------------------------------------------------------
    | Security Settings
    |--------------------------------------------------------------------------
    */

    'security' => [
        // Rate limiting settings
        'rate_limits' => [
            'payment_creation' => [
                'max_attempts' => env('PAYMENT_RATE_LIMIT_MAX', 5),
                'decay_minutes' => env('PAYMENT_RATE_LIMIT_DECAY', 60),
            ],
            'webhook_processing' => [
                'max_attempts' => env('WEBHOOK_RATE_LIMIT_MAX', 100),
                'decay_minutes' => env('WEBHOOK_RATE_LIMIT_DECAY', 1),
            ],
        ],
        
        // IP whitelisting
        'trusted_proxies' => explode(',', env('TRUSTED_PROXIES', '')),
        
        // API security
        'require_https' => env('REQUIRE_HTTPS', false),
        'api_version_header' => env('API_VERSION_HEADER', 'X-API-Version'),
        
        // Fraud detection
        'fraud_detection' => [
            'enabled' => env('FRAUD_DETECTION_ENABLED', true),
            'max_amount_per_hour' => env('FRAUD_MAX_AMOUNT_PER_HOUR', 10000),
            'max_transactions_per_hour' => env('FRAUD_MAX_TRANSACTIONS_PER_HOUR', 20),
            'suspicious_countries' => explode(',', env('FRAUD_SUSPICIOUS_COUNTRIES', '')),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Logging Settings
    |--------------------------------------------------------------------------
    */

    'logging' => [
        'log_requests' => env('PAYMENT_LOG_REQUESTS', true),
        'log_responses' => env('PAYMENT_LOG_RESPONSES', true),
        'log_webhooks' => env('PAYMENT_LOG_WEBHOOKS', true),
        'log_security_events' => env('PAYMENT_LOG_SECURITY', true),
        'sensitive_fields' => [
            'card_number',
            'cvv',
            'password',
            'secret',
            'token',
            'api_key',
            'webhook_secret',
        ],
    ],

];