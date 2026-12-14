<?php

declare(strict_types=1);

use App\Models\Customer;
use Laravel\Cashier\Console\WebhookCommand;
use Laravel\Cashier\Invoices\DompdfInvoiceRenderer;

// use Laravel\Cashier\Invoices\LaravelPdfInvoiceRenderer;

return [

    /*
    |--------------------------------------------------------------------------
    | 課金対象のモデル
    |--------------------------------------------------------------------------
    |
    | 課金対象は App\Models\Customer（主キーは user_id）。既存の決済処理との互換性を保つため、
    | Cashier の stripe_id はアクセサを通じて既存の stripe_customer_id を読み書きする。
    |
    */

    'model' => env('CASHIER_MODEL', Customer::class),

    /*
    |--------------------------------------------------------------------------
    | Stripe の API キー
    |--------------------------------------------------------------------------
    |
    | 公開キーは Stripe.js で使う。シークレットキーはサーバー側の API 呼び出しに限って使う。
    |
    */

    'key' => env('STRIPE_KEY'),

    'secret' => env('STRIPE_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | Cashier の画面のパス
    |--------------------------------------------------------------------------
    |
    | 支払い確認など、Cashier が提供する画面の基準となるパス。
    |
    */

    'path' => env('CASHIER_PATH', 'stripe'),

    /*
    |--------------------------------------------------------------------------
    | Stripe の Webhook
    |--------------------------------------------------------------------------
    |
    | 署名用の秘密鍵で送信元を検証し、tolerance で署名時刻と現在時刻のずれを制限する。
    |
    */

    'webhook' => [
        'secret' => env('STRIPE_WEBHOOK_SECRET'),
        'tolerance' => env('STRIPE_WEBHOOK_TOLERANCE', 300),
        'events' => WebhookCommand::DEFAULT_EVENTS,
    ],

    /*
    |--------------------------------------------------------------------------
    | 決済通貨
    |--------------------------------------------------------------------------
    |
    | Stripe が対応する通貨から課金時の既定値を選ぶ。
    |
    */

    'currency' => env('CASHIER_CURRENCY', 'jpy'),

    /*
    |--------------------------------------------------------------------------
    | 通貨の表示形式
    |--------------------------------------------------------------------------
    |
    | 金額表示に en 以外のロケールを使う場合は PHP の intl 拡張が必要。
    |
    */

    'currency_locale' => env('CASHIER_CURRENCY_LOCALE', 'en'),

    /*
    |--------------------------------------------------------------------------
    | 支払い確認の通知
    |--------------------------------------------------------------------------
    |
    | 追加認証が必要な顧客に自動で通知するには、Stripe の Webhook を受信する必要がある。
    |
    */

    'payment_notification' => env('CASHIER_PAYMENT_NOTIFICATION'),

    /*
    |--------------------------------------------------------------------------
    | 請求書の設定
    |--------------------------------------------------------------------------
    |
    | HTML の請求書を PDF に変換するときの描画方法と用紙サイズを指定する。
    |
    */

    'invoices' => [
        // DompdfInvoiceRenderer::class または LaravelPdfInvoiceRenderer::class を指定する。
        'renderer' => env('CASHIER_INVOICE_RENDERER', DompdfInvoiceRenderer::class),

        'options' => [
            // 用紙サイズは letter、legal、A4 から選ぶ。
            'paper' => env('CASHIER_PAPER', 'letter'),

            'remote_enabled' => env('CASHIER_REMOTE_ENABLED', false),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Stripe のログ出力先
    |--------------------------------------------------------------------------
    |
    | Stripe ライブラリのログを出力するチャンネルを logging の設定から選ぶ。
    |
    */

    'logger' => env('CASHIER_LOGGER'),

];
