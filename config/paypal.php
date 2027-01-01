<?php

$mode = strtolower(trim((string) env('PAYPAL_MODE', 'sandbox')));

return [
    'sandbox' => [
        'client_id'     => env('PAYPAL_SANDBOX_CLIENT_ID', ''),
        'client_secret' => env('PAYPAL_SANDBOX_CLIENT_SECRET', ''),
        'access_token_url' => rtrim(trim((string) env('PAYPAL_SANDBOX_TOKEN_URL')), '/') ?: 'https://api-m.sandbox.paypal.com/v1/oauth2/token',
        'paypal_api_url' => rtrim(trim((string) env('PAYPAL_SANDBOX_REST_CHECKOUT_URL')), '/') ?: 'https://api-m.sandbox.paypal.com/v2/checkout'
    ],
    'live' => [
        'client_id'     => env('PAYPAL_LIVE_CLIENT_ID', ''),
        'client_secret' => env('PAYPAL_LIVE_CLIENT_SECRET', ''),
        'access_token_url' => rtrim(trim((string) env('PAYPAL_LIVE_TOKEN_URL')), '/') ?: 'https://api-m.paypal.com/v1/oauth2/token',
        'paypal_api_url' => rtrim(trim((string) env('PAYPAL_LIVE_REST_CHECKOUT_URL')), '/') ?: 'https://api-m.paypal.com/v2/checkout'
    ],
    'mode' => $mode,
    'currency'       => env('PAYPAL_CURRENCY', 'EUR'),
    'locale'         => env('PAYPAL_LOCALE', 'en-US'), // force gateway language  i.e. it_IT, es_ES, en_US ... (for express checkout only)
    'validate_ssl'   => env('PAYPAL_VALIDATE_SSL', true), // Validate SSL when creating api client.
    'brand_name'     => env('PAYPAL_BRAND_NAME', '')
];
