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

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-4-hydrogen'),
        'thinking_level' => env('GEMINI_THINKING_LEVEL', 'low'),
        'typo_check_enabled' => env('GEMINI_TYPO_CHECK_ENABLED', true),
        'ai_chat_enabled' => env('GEMINI_AI_CHAT_ENABLED', true),
        'chat_max_limit' => env('GEMINI_CHAT_MAX_LIMIT', 10),
    ],

    'line' => [
        'destination' => env('LINEBOT_DESTINATION', 'Uefe30de3b397426776d7881f595de10a'),
        'channel_secret' => env('LINEBOT_CHANNEL_SECRET'),
        'channel_access_token' => env('LINEBOT_CHARLIE_CHANNEL_ACCESS_TOKEN'),
        'address' => env('LINEBOT_ADDRESS', 'https://api.line.me/v2/bot/message'),
        'content_address' => env('LINEBOT_CONTENT_ADDRESS', 'https://api-data.line.me/v2/bot/message/'),
        'photo_path' => env('APP_PHOTO_PATH', 'UploadPhoto'),
        'admin_secret' => env('LINEBOT_ADMIN_SECRET'),
    ],

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
        'ssl_verify' => env('TELEGRAM_SSL_VERIFY'),
        'photo_path' => env('APP_PHOTO_PATH'),
    ],

];
