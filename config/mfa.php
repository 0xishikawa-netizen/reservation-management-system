<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| 多要素認証（MFA）
|--------------------------------------------------------------------------
| 6 桁の TOTP を使う。SMS は SIM スワップに弱いため、単独では認証要件を満たさない。
| 値はすべて設定で変更できるようにする（ハードコードしない）。
*/

return [

    'sms' => [
        // SMS 配信サービスは未契約。log は認証コードを出力せず、テスト時は模擬実装を使う。
        'driver' => env('MFA_SMS_DRIVER', 'log'),

        'otp' => [
            'length' => (int) env('MFA_OTP_LENGTH', 6),
            'ttl_seconds' => (int) env('MFA_OTP_TTL_SECONDS', 300),
            // 認証に失敗できる回数。上限に達したらコードを失効させる。
            'max_attempts' => (int) env('MFA_OTP_MAX_ATTEMPTS', 5),
        ],

        'resend' => [
            'min_interval_seconds' => (int) env('MFA_OTP_RESEND_INTERVAL', 60),
            'max_per_hour' => (int) env('MFA_OTP_RESEND_MAX_PER_HOUR', 5),
        ],

        'rate_limit' => [
            'verify_per_minute' => (int) env('MFA_OTP_VERIFY_PER_MINUTE', 5),
            'send_per_ip_per_hour' => (int) env('MFA_OTP_SEND_PER_IP_PER_HOUR', 10),
        ],

        // 期限切れチャレンジの保持日数（model:prune）
        'retention_days' => (int) env('MFA_SMS_RETENTION_DAYS', 7),
    ],

    /*
    |----------------------------------------------------------------------
    | 信頼済み端末
    |----------------------------------------------------------------------
    | 一度 TOTP チャレンジを通過した端末を一定期間「信頼済み」として記憶し、
    | 次回以降のログインでは TOTP チャレンジを省略する（毎回のコード入力の手間を減らす）。
    | あくまで「端末単位・期限付き」の緩和であり、パスワードだけで管理画面に入れる
    | わけではない（初回は必ず TOTP を通す）。TOTP を無効化・再生成した場合は
    | 既存の信頼済み端末をすべて無効化する（AuditAuthEvents）。
    */
    'trusted_device' => [
        'enabled' => (bool) env('MFA_TRUSTED_DEVICE_ENABLED', true),
        'cookie' => env('MFA_TRUSTED_DEVICE_COOKIE', 'app_trusted_device'),
        'ttl_days' => (int) env('MFA_TRUSTED_DEVICE_TTL_DAYS', 365),
    ],

];
