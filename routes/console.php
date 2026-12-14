<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('reservations:prune-slots')
    ->dailyAt('03:30')
    ->withoutOverlapping();

// 予約受付期間分の勤務枠を基本シフトから生成する。同じ期間に再実行しても重複させない。
// monthly 方式なら開放日を迎えた朝に翌月分がまとめて作られる。
Schedule::command('shifts:generate')
    ->dailyAt('06:00')
    ->withoutOverlapping();

Schedule::command('tickets:expire')->dailyAt('03:00')->withoutOverlapping();

Schedule::command('tickets:reconcile')->dailyAt('03:15')->withoutOverlapping();

// 支払期限を過ぎた仮予約を毎分失効させる。再実行しても同じ予約を二重に処理しない。
Schedule::command('payments:expire')->everyMinute()->withoutOverlapping();

// 決済の突合（read-only）。差異があれば非 zero exit で失敗として記録される。
Schedule::command('payments:reconcile')->dailyAt('03:45')->withoutOverlapping();

// タイムアウトなどで結果が不明な返金は、同じ冪等キーで再送して結果を確認する。
Schedule::command('payments:settle-pending-refunds')->everyTenMinutes()->withoutOverlapping();

Schedule::command('memberships:grant-current')->dailyAt('04:00')->withoutOverlapping();

Schedule::command('memberships:expire-grace')->dailyAt('04:15')->withoutOverlapping();

// 利用権の突合（read-only）。差異があれば非 zero exit。
Schedule::command('memberships:reconcile')->dailyAt('04:30')->withoutOverlapping();

// DB 使用量を日次で記録し、しきい値を超えたら 0 以外の終了コードを返す。
Schedule::command('db:snapshot-size')->dailyAt('02:45')->withoutOverlapping();

// 技術ログの保持期間 prune（webhook_events / audit_logs。open / failed / 金銭・PII は保持）。
Schedule::command('system:prune-technical-logs')->dailyAt('02:40')->withoutOverlapping();

// 外部予約サービスの API 仕様が未確定のため、同期間隔は設定で変更できるようにする。
Schedule::command('reservations:dispatch-outbox')->everyMinute()->withoutOverlapping();
Schedule::command('reservations:poll-external')
    ->cron((string) config('reservation_integration.inbound.poll_cron', '*/15 * * * *'))
    ->withoutOverlapping();
Schedule::command('reservations:reconcile-providers')
    ->cron((string) config('reservation_integration.reconcile.cron', '0 5 * * *'))
    ->withoutOverlapping();
Schedule::command('reservations:prune-sync-logs')->dailyAt('02:50')->withoutOverlapping();

// DB と storage/app のバックアップ、世代整理、健全性監視。
Schedule::command('backup:clean')->dailyAt('01:00')->withoutOverlapping();
Schedule::command('backup:run')->dailyAt('01:30')->withoutOverlapping();
Schedule::command('backup:monitor')->dailyAt('07:00')->withoutOverlapping();
