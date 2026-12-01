<?php

declare(strict_types=1);

use CryptPays\Config\ClientConfig;

return [
    // Static trusted deployment configuration; never populate from request data.
    'base_uri' => env('CRYPTPAYS_BASE_URI', ClientConfig::DEFAULT_BASE_URI),

    'http' => [
        'connect_timeout_seconds' => (float) env('CRYPTPAYS_CONNECT_TIMEOUT', 5),
        'request_timeout_seconds' => (float) env('CRYPTPAYS_REQUEST_TIMEOUT', 15),
        'user_agent' => env('CRYPTPAYS_USER_AGENT', 'cryptpays-laravel/0.1.0'),
        'allow_insecure_http' => (bool) env('CRYPTPAYS_ALLOW_INSECURE_HTTP', false),

        // Container service IDs. Leave null to use the package defaults.
        'client' => null,
        'request_factory' => null,
        'stream_factory' => null,
    ],

    'retry' => [
        'safe_reads' => (bool) env('CRYPTPAYS_RETRY_SAFE_READS', false),
        'max_attempts' => (int) env('CRYPTPAYS_RETRY_MAX_ATTEMPTS', 3),
        'initial_delay_milliseconds' => (int) env('CRYPTPAYS_RETRY_INITIAL_DELAY_MS', 100),
        'maximum_delay_milliseconds' => (int) env('CRYPTPAYS_RETRY_MAXIMUM_DELAY_MS', 1000),
        'status_codes' => [429, 502, 503, 504],
    ],

    'callback' => [
        // Required for verification. This is the externally registered hostname,
        // never a value read from Host or X-Forwarded-Host at request time.
        'hostname' => env('CRYPTPAYS_CALLBACK_HOSTNAME'),
        'transport' => env('CRYPTPAYS_CALLBACK_TRANSPORT', 'json_post'),
        'freshness_window_seconds' => (int) env('CRYPTPAYS_CALLBACK_FRESHNESS_SECONDS', 300),
        'refresh_public_key_on_verification_failure' => true,

        // Optional PEM override. Normally the public key is fetched and cached.
        'public_key' => env('CRYPTPAYS_CALLBACK_PUBLIC_KEY'),
        'public_key_cache' => [
            'enabled' => (bool) env('CRYPTPAYS_CALLBACK_KEY_CACHE', true),
            'store' => env('CRYPTPAYS_CALLBACK_KEY_CACHE_STORE'),
            'key' => env('CRYPTPAYS_CALLBACK_KEY_CACHE_KEY', 'cryptpays:callback-public-key:v1'),
            'ttl_seconds' => (int) env('CRYPTPAYS_CALLBACK_KEY_CACHE_TTL', 3600),
            'refresh_cooldown_seconds' => 60,
        ],
    ],
];
