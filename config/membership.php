<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| 月額プランの利用権と継続課金
|--------------------------------------------------------------------------
| - 利用可否は memberships.status で判定する。Stripe の契約状態を直接使わない。
| - 設定値は環境変数で変更できるようにする。
| - 無断キャンセル時の扱いは settings テーブルの membership.no_show_policy を優先する。
*/

return [

    // 無断キャンセル時の利用回数の扱いは予約時に記録し、設定を変更しても既存の予約には適用しない。
    // consume : RELEASE +1 → CONSUME -1（1 回消化）
    // restore : RELEASE +1 のみ（回数を返す）
    'no_show_policy' => env('MEMBERSHIP_NO_SHOW_POLICY', 'consume'),

    // 請求の支払いに失敗しても、初回の失敗では利用を停止せず猶予期間を設ける。
    'grace' => [
        // 猶予期間の上限日数。Stripe の再試行が続いても延長しない。
        'max_days' => (int) env('MEMBERSHIP_GRACE_MAX_DAYS', 14),
        // 猶予期限（grace_until）の計算方法
        // stripe  : Stripe の next_payment_attempt / current_period_end を優先し、無ければ max_days。
        // fixed   : 常に now + max_days。
        'source' => env('MEMBERSHIP_GRACE_SOURCE', 'stripe'),
    ],

    // 予約を受け付ける契約状態の一覧。MembershipStatus::isBookable と一致させる。
    'bookable_statuses' => ['active', 'grace', 'canceling'],
];
