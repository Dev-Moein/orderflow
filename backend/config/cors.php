<?php

$isProduction = env('APP_ENV', 'production') === 'production';

$defaultOrigins = $isProduction
    ? ''
    : 'http://localhost:5173,http://127.0.0.1:5173';

$allowedOrigins = array_values(array_filter(
    array_map(
        static fn (string $origin): string => trim($origin),
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', $defaultOrigins)),
    ),
    static fn (string $origin): bool => $origin !== '' && (! $isProduction || $origin !== '*'),
));

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Allowed origins are loaded from CORS_ALLOWED_ORIGINS (comma-separated).
    | Production never falls back to wildcard origins. Bearer token auth is
    | used instead of cookies, so supports_credentials remains false.
    |
    */

    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => $allowedOrigins,

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,

];
