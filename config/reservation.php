<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| 予約と外部連携
|--------------------------------------------------------------------------
| - authority は予約の確定基準を指定する。local ではこのアプリの DB への保存で予約が確定する。
| - gateway は外部サービスとの通信を担い、authority とは別に設定する。実サービスへの接続は未実装。
*/

return [

    // 予約の確定基準。外部連携を有効にした場合に使えるのは local のみ。
    'authority' => env('RESERVATION_AUTHORITY', 'local'),

    // 外部サービスへ接続しない場合は null。
    'gateway' => env('EXTERNAL_RESERVATION_GATEWAY', 'null'),

    'gateways' => [
        'null' => [
            'class' => 'App\\Modules\\ExternalIntegration\\Gateways\\Reservation\\NullExternalReservationGateway',
        ],
        'peak_manager' => [
            'class' => 'App\\Modules\\ExternalIntegration\\Gateways\\Reservation\\PeakManagerReservationGateway',
            'base_url' => env('PEAK_MANAGER_BASE_URL'),
            'api_key' => env('PEAK_MANAGER_API_KEY'),
        ],
        'salon_board' => [
            'class' => 'App\\Modules\\ExternalIntegration\\Gateways\\Reservation\\SalonBoardReservationGateway',
            'base_url' => env('SALON_BOARD_BASE_URL'),
            'api_key' => env('SALON_BOARD_API_KEY'),
        ],
    ],

    /*
    | 予約スロット
    | - slot_minutes : reservation_resource_slots の粒度。顧客予約の開始時刻はこの倍数に限定。
    | - allow_admin_free_time : true のとき管理者は任意時刻予約可。占有スロットは start=floor / end=ceil。
    */
    'slot_minutes' => (int) env('RESERVATION_SLOT_MINUTES', 5),
    'allow_admin_free_time' => (bool) env('RESERVATION_ALLOW_ADMIN_FREE_TIME', false),

    // 支払い待ちの仮予約で枠を確保する時間（分）
    'hold_minutes' => (int) env('RESERVATION_HOLD_MINUTES', 10),

    // 営業時間の既定（settings テーブル未投入時のフォールバック）
    'business_hours' => [
        'open' => '10:00',
        'close' => '22:00',
    ],

    // 予約開始までの残り時間に応じた返金率。上から順に最初に一致した段階を適用する。
    'cancellation' => [
        'tiers' => [
            ['min_hours_before' => 48, 'refund_percent' => 100],
            ['min_hours_before' => 24, 'refund_percent' => 50],
            ['min_hours_before' => 0, 'refund_percent' => 0],
        ],
        'no_show_refund_percent' => 0,
    ],

    // 顧客に予約完了を表示できる条件
    // local では DB のコミット時に確定する。
    // 外部サービスを基準とする場合は、外部への登録成功を待つ必要がある。
    'customer_confirmation_requires_external_success' => env('RESERVATION_AUTHORITY', 'local') !== 'local',
];
