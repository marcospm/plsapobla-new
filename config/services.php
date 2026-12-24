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

    // Bot de avisos. El token va solo en variables de entorno, nunca en el código.
    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'bot_username' => env('TELEGRAM_BOT_USERNAME', 'plsapobla_bot'),
        'chat_id' => env('TELEGRAM_CHAT_ID'),
        // Clave que Telegram manda en cada llamada al webhook (X-Telegram-Bot-Api-Secret-Token). Vacía = webhook cerrado.
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
    ],

    // Copia diaria de la base en el Google Drive del administrador (php artisan copia:base). Todo secreto: solo en el servidor.
    'google_drive' => [
        'client_id' => env('GOOGLE_DRIVE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_DRIVE_CLIENT_SECRET'),
        'refresh_token' => env('GOOGLE_DRIVE_REFRESH_TOKEN'),
    ],

    // PIN extra para entrar en Configuraciones y Configuración web (vacío = sin PIN).
    'configuraciones_pin' => env('CONFIGURACIONES_PIN', ''),

];
