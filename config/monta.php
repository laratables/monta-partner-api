<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Monta Partner API Credentials
    |--------------------------------------------------------------------------
    |
    | Your clientId and clientSecret from Monta Hub (Account Settings →
    | Integrations → Partner API). These should live in .env — never commit
    | them to version control.
    |
    */

    'client_id'     => env('MONTA_CLIENT_ID'),
    'client_secret' => env('MONTA_CLIENT_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | API Base URL & Version
    |--------------------------------------------------------------------------
    */

    'base_url' => env('MONTA_BASE_URL', 'https://partner-api.monta.com/api/v1'),
    'version'  => env('MONTA_API_VERSION', 'v1'),

    /*
    |--------------------------------------------------------------------------
    | Token Cache
    |--------------------------------------------------------------------------
    |
    | Access tokens are short-lived. The client caches them using Laravel's
    | cache store below. Set ttl_buffer_seconds to refresh the token this
    | many seconds before it actually expires (avoids clock-skew races).
    | Leave the store null to use the application's default cache store.
    |
    */

    'cache' => [
        'store'              => env('MONTA_CACHE_STORE'),
        'key'                => 'monta_access_token',
        'ttl_buffer_seconds' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP Client Options
    |--------------------------------------------------------------------------
    |
    | Retries apply to GET requests only: on 5xx, 429 (honouring Retry-After,
    | capped at 5s) and connection errors. Writes (POST/PATCH/PUT/DELETE) are
    | never retried, so a server error can't start the same charge twice.
    |
    */

    'http' => [
        'timeout'         => env('MONTA_HTTP_TIMEOUT', 30),
        'connect_timeout' => env('MONTA_HTTP_CONNECT_TIMEOUT', 10),
        'retry'           => [
            'times' => 2,
            'sleep' => 100, // milliseconds
        ],
    ],

];
