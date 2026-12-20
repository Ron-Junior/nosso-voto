<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'pinterest' => [
        'fetch_metadata' => env('PINTEREST_FETCH_METADATA', true),
        'timeout' => (int) env('PINTEREST_METADATA_TIMEOUT', 4),
    ],

    'instagram' => [
        'driver' => env('INSTAGRAM_DRIVER', 'auto'),
        'client_id' => env('INSTAGRAM_CLIENT_ID'),
        'client_secret' => env('INSTAGRAM_CLIENT_SECRET'),
        'redirect_uri' => env('INSTAGRAM_REDIRECT_URI'),
        'scopes' => env('INSTAGRAM_SCOPES', 'instagram_business_basic'),
        'oauth_base_url' => env('INSTAGRAM_OAUTH_BASE_URL', 'https://www.instagram.com'),
        'api_base_url' => env('INSTAGRAM_API_BASE_URL', 'https://api.instagram.com'),
        'graph_base_url' => env('INSTAGRAM_GRAPH_BASE_URL', 'https://graph.instagram.com'),
        'graph_version' => env('INSTAGRAM_GRAPH_VERSION', 'v21.0'),
        'timeout' => (int) env('INSTAGRAM_API_TIMEOUT', 10),
        'media_limit' => (int) env('INSTAGRAM_SYNC_MEDIA_LIMIT', 25),
    ],

    'payments' => [
        'driver' => env('GIFTS_GATEWAY_DRIVER', 'simulated'),
        'vendor_billing_driver' => env('VENDOR_BILLING_GATEWAY_DRIVER', env('GIFTS_GATEWAY_DRIVER', 'simulated')),
        'default_provider' => env('GIFTS_DEFAULT_GATEWAY', 'asaas'),
        'asaas' => [
            'webhook_token' => env('ASAAS_WEBHOOK_TOKEN'),
        ],
        'mercadopago' => [
            'public_key' => env('MERCADOPAGO_PUBLIC_KEY'),
            'access_token' => env('MERCADOPAGO_ACCESS_TOKEN'),
            'webhook_secret' => env('MERCADOPAGO_WEBHOOK_SECRET'),
            'base_url' => env('MERCADOPAGO_API_BASE_URL', 'https://api.mercadopago.com'),
            'timeout' => (int) env('MERCADOPAGO_API_TIMEOUT', 15),
        ],
    ],

];
