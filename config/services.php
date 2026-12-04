<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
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

    'paddle' => [
        'env'            => env('PADDLE_ENV', 'sandbox'),
        'client_token'   => env('PADDLE_CLIENT_TOKEN'),
        'api_key'        => env('PADDLE_API_KEY'),
        'webhook_secret' => env('PADDLE_WEBHOOK_SECRET'),
    ],

    'safepay' => [
        'key' => env('SAFEPAY_API_KEY'),
        'secret' => env('SAFEPAY_SECRET_KEY'),
    ],

    'shipmentbeat' => [
        'base_url' => env('SHIPMENTBEAT_BASE_URL', 'https://api.shipmentbeat.com'),
        'api_key' => env('SHIPMENTBEAT_API_KEY'),
        'webhook_secret' => env('SHIPMENTBEAT_WEBHOOK_SECRET'),
    ],

];
