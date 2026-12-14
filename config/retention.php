<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| 技術ログの保持期間
|--------------------------------------------------------------------------
| ここで削除の対象にするのは技術ログだけ。顧客・予約・回数券や利用権の台帳・決済・返金などの
| 業務データは期間を設けずに保持する。
| 各日数は会計士と店舗に確認して確定するまでの暫定値。
*/

return [

    // model:prune が参照。単位＝日。
    'prune' => [

        // Stripe webhook 受信記録（payload は保持しない）
        'webhook_events' => [
            'success_days' => (int) env('RETENTION_WEBHOOK_EVENTS_DAYS', 90),
            // 失敗した記録は解決するまで削除しない。
            'keep_failed' => true,
        ],

        // 外部予約同期ログ
        'sync_logs' => [
            'success_days' => (int) env('RETENTION_SYNC_LOGS_SUCCESS_DAYS', 30),
            'failed_days' => (int) env('RETENTION_SYNC_LOGS_FAILED_DAYS', 180),
        ],

        // 監査ログ：金銭・個人情報操作は長期、その他は短期
        'audit_logs' => [
            'low_value_days' => (int) env('RETENTION_AUDIT_LOGS_LOW_DAYS', 365),
            // 次のカテゴリは長期保存のため削除対象から除く。
            'keep_categories' => ['payment', 'refund', 'ticket_grant', 'ticket_revoke', 'membership', 'pii'],
        ],

        // 二重予約防止スロット：過去・無効予約分のみ削除（未来 + 有効予約は保持）
        'reservation_resource_slots' => [
            'past_days' => (int) env('RETENTION_RESERVATION_SLOTS_PAST_DAYS', 14),
        ],

        // 外部予約連携の技術ログ。open、failed、needs_attention は保持する。
        'reservation_sync' => [
            'events_days' => (int) env('RETENTION_RSV_SYNC_EVENTS_DAYS', 60),
            'outbox_days' => (int) env('RETENTION_RSV_SYNC_OUTBOX_DAYS', 30),
            'conflicts_days' => (int) env('RETENTION_RSV_SYNC_CONFLICTS_DAYS', 180),
        ],
    ],

    // Stripe の Webhook の本文を暗号化して DB 外に短期間保存する場合の設定。既定では無効。
    'webhook_payload_archive' => [
        'enabled' => (bool) env('STRIPE_ARCHIVE_WEBHOOK_PAYLOAD', false),
        'disk' => env('STRIPE_ARCHIVE_WEBHOOK_DISK', 'local'),
        'days' => (int) env('STRIPE_ARCHIVE_WEBHOOK_DAYS', 30),
    ],

    // DB 容量アラート（システム状態ページ / 日次通知）
    'db_size_alert_mb' => (int) env('DB_SIZE_ALERT_MB', 3584),
];
