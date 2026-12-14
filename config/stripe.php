<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Stripe による課金
|--------------------------------------------------------------------------
| - Cashier で課金契約を管理し、月ごとの利用可能回数は Membership で管理する。
| - テストモードのみ使う。local と testing では本番キーを検出すると
|     AppServiceProvider::boot() で例外を投げて起動を中止する。
| - DB に保存するのは ID と要約のみ。カード情報や応答全体は保存しない。
*/

return [

    'key' => env('STRIPE_KEY'),
    'secret' => env('STRIPE_SECRET'),
    'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),

    'currency' => env('CASHIER_CURRENCY', 'jpy'),

    /*
    | 売上の確定方法（capture_method）
    | - automatic は決済と同時に売上を確定する。外部登録に失敗した場合は返金による補償が必要。
    | - manual は与信枠を確保すると authorized、売上確定後に paid となる。
    |                 外部への予約登録を挟む場合は登録成功後に売上を確定する想定だが、
    |                 現在は local で処理するため外部登録は行わない。外部連携時の利用可否は未確定。
    */
    'capture_method' => env('STRIPE_CAPTURE_METHOD', 'manual'),

    /*
    | Stripe API HTTP 設定
    */
    'http' => [
        'timeout' => (int) env('STRIPE_HTTP_TIMEOUT', 30),
        'connect_timeout' => (int) env('STRIPE_HTTP_CONNECT_TIMEOUT', 10),
        'max_network_retries' => (int) env('STRIPE_MAX_NETWORK_RETRIES', 2),
    ],

    /*
    | 決済・返金の冪等キーは保存済みの操作 ID から生成する。
    | 再試行の回数や理由を含めると同じ操作でもキーが変わり、
    | 二重課金や返金漏れにつながる。
    */
    'idempotency_key_templates' => [
        'payment_intent_create' => 'pi-create:{payment_operation_id}',
        'payment_intent_capture' => 'pi-capture:{payment_operation_id}',
        'payment_intent_cancel' => 'pi-cancel:{payment_operation_id}',
        'refund' => 'refund:{refund_operation_id}',
        // 継続課金のキーには保存済みの memberships.membership_operation_id を使う。
        // 契約の作成と即時解約は、再送やジョブの再実行で重複しないようキーを固定する。
        // 解約予約と再開は繰り返せるため、{bucket} に操作ごとの ID を入れる。
        // 操作が成功するまでは同じキーになり、成功後の操作は古い応答を再利用しない。
        'subscription_create' => 'sub-create:{membership_operation_id}',
        'subscription_cancel' => 'sub-cancel:{membership_operation_id}:{bucket}',
        'subscription_resume' => 'sub-resume:{membership_operation_id}:{bucket}',
        'subscription_cancel_now' => 'sub-cancel-now:{membership_operation_id}',
    ],

    /*
    | Stripe ダッシュボードで購読する Webhook イベント。
    | 次の定数の和集合と一致させる。
    |     App\Domain\Payment\Webhook\StripeWebhookProcessor::PAYMENT_HANDLED
    |     App\Domain\Membership\Webhook\MembershipWebhookHandler::HANDLED
    */
    'handled_events' => [
        // 単発決済と返金
        'payment_intent.succeeded',
        'payment_intent.amount_capturable_updated',
        'payment_intent.payment_failed',
        'payment_intent.canceled',
        'charge.refunded',
        // 月額プランの請求と契約
        'invoice.paid',
        'invoice.payment_failed',
        'invoice.payment_action_required',
        'customer.subscription.created',
        'customer.subscription.updated',
        'customer.subscription.deleted',
    ],
];
