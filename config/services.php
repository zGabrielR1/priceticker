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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY', env('RESEND_KEY')),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'pushover' => [
        'token' => env('PUSHOVER_APP_TOKEN'),
    ],

    // A deals group on WhatsApp, reached through green-api.com. See docs/comparator.md.
    'whatsapp_group' => [
        'api_url' => env('GREEN_API_URL', 'https://api.green-api.com'),
        'instance' => env('GREEN_API_INSTANCE'),
        'token' => env('GREEN_API_TOKEN'),
        'chat_id' => env('WHATSAPP_GROUP_ID'),
        'daily_limit' => (int) env('WHATSAPP_GROUP_DAILY_LIMIT', 8),
    ],

    'fcm' => [
        'service_account_json' => env('FCM_SERVICE_ACCOUNT_JSON'),
        'service_account_path' => env('FCM_SERVICE_ACCOUNT_PATH'),
    ],

    // Render sets RENDER_EXTERNAL_URL. Elsewhere nothing is requested.
    'keep_awake' => [
        'url' => env('KEEP_AWAKE_URL', env('RENDER_EXTERNAL_URL')),
    ],

];
