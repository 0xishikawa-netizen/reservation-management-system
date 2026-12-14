<?php

return [

    /*
    |--------------------------------------------------------------------------
    | 外部サービスの設定
    |--------------------------------------------------------------------------
    |
    | 各パッケージが共通の設定から外部サービスの認証情報を取得できるようにする。
    |
    */

    'postmark' => [
        'key' => env('POSTMAPP_API_KEY'),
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

    // Laravel Socialite を使った Google ログイン。
    // 認証情報は .env のみで管理し、リポジトリには実際の値を含めない。
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', env('APP_URL').'/auth/google/callback'),
    ],

];
