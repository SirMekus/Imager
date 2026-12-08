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

    'pixel_forge' => [
        'url' => env('PIXEL_FORGE_URL') ?: 'https://pixelforge.promptedit.dev/v1',
        'key' => env('PIXEL_FORGE_KEY'),
        'secret_key' => env('PIXEL_FORGE_SECRET_KEY'),
        'timeout' => (int) env('PIXEL_FORGE_TIMEOUT', 20),
        // Reject webhooks whose signed timestamp is older/newer than this (seconds).
        'webhook_tolerance' => (int) env('PIXEL_FORGE_WEBHOOK_TOLERANCE', 300),
    ],

    // Markup applied on top of provider cost, in basis points (2500 = 25%).
    'markup_bps' => (int) env('PRICE_MARKUP_BPS', 2500),

];
