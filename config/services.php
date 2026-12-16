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

    'telegram' => [
        'token' => env('TELEGRAM_BOT_TOKEN'),
        'chat_id' => env('TELEGRAM_CHAT_ID'),
        // Pakai "?: default" (bukan env default): env yang terisi string kosong
        // tetap jatuh ke topik bawaan, jadi pesan tidak pernah nyasar ke General.
        'thread_error' => env('TELEGRAM_THREAD_ERROR') ?: 3,
        'thread_review' => env('TELEGRAM_THREAD_REVIEW') ?: 2,
        'thread_payment' => env('TELEGRAM_THREAD_PAYMENT') ?: 114,
        // Topik laporan user ("sudah bayar tapi VIP tidak aktif") — dipisah dari
        // thread_error supaya laporan pembayaran tidak tercampur error website.
        'thread_issue' => env('TELEGRAM_THREAD_ISSUE') ?: 131,
    ],

    'midtrans' => [
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'client_key' => env('MIDTRANS_CLIENT_KEY'),
        'is_production' => (bool) env('MIDTRANS_IS_PRODUCTION', false),
    ],
];
