<?php

declare(strict_types=1);
use App\Domain\Integration\Provider\MockReservationProvider;
use App\Domain\Integration\Provider\PeakManagerReservationProvider;
use App\Domain\Integration\Provider\SalonBoardReservationProvider;

/*
|--------------------------------------------------------------------------
| 外部予約サービスとの連携
|--------------------------------------------------------------------------
| - active_provider が未登録なら、別の連携先へ切り替えずに起動を中止する。
| - 動作するのは mock のみ。peak_manager と salon_board は API の仕様が未確定のため、
|   未設定として扱い、外部へのリクエストを送らない。
*/

return [

    // mock | peak_manager | salon_board | null（無効）
    // 既定は null（未設定デプロイでは連携を動かさない）。ローカル / デモは .env で mock を指定する。
    'active_provider' => env('RESERVATION_INTEGRATION_PROVIDER', 'null'),

    'providers' => [
        'mock' => [
            'class' => MockReservationProvider::class,
        ],
        'peak_manager' => [
            'class' => PeakManagerReservationProvider::class,
            // API の仕様が確定してから環境変数で設定する。実際の値はここに書かない。
            'base_url' => env('PEAK_MANAGER_BASE_URL'),
            'api_key' => env('PEAK_MANAGER_API_KEY'),
        ],
        'salon_board' => [
            'class' => SalonBoardReservationProvider::class,
            'base_url' => env('SALON_BOARD_BASE_URL'),
            'api_key' => env('SALON_BOARD_API_KEY'),
        ],
    ],

    'inbound' => [
        'enabled' => (bool) env('RESERVATION_INTEGRATION_INBOUND', true),
        // 直近何分間の予約を取得するか。重複は対応表と予約内容のハッシュで判定する。
        'window_minutes' => (int) env('RESERVATION_INTEGRATION_INBOUND_WINDOW_MIN', 4320), // 3 日
        'poll_cron' => env('RESERVATION_INTEGRATION_POLL_CRON', '*/15 * * * *'),
        'chunk' => 100,
    ],

    'outbox' => [
        'enabled' => (bool) env('RESERVATION_INTEGRATION_OUTBOUND', true),
        'max_attempts' => (int) env('RESERVATION_INTEGRATION_OUTBOX_MAX_ATTEMPTS', 6),
        // 再試行までの待ち時間は試行ごとに倍にし、上限を超えないようにする。
        'backoff_base_seconds' => (int) env('RESERVATION_INTEGRATION_OUTBOX_BACKOFF', 30),
        'backoff_cap_seconds' => 3600,
        'batch' => 25,
    ],

    'reconcile' => [
        'cron' => env('RESERVATION_INTEGRATION_RECONCILE_CRON', '0 5 * * *'),
        'window_days' => (int) env('RESERVATION_INTEGRATION_RECONCILE_WINDOW_DAYS', 14),
    ],
];
