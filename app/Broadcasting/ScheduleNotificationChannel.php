<?php

declare(strict_types=1);

namespace App\Broadcasting;

use App\Domain\Auth\MfaPolicy;
use App\Models\User;

/**
 * オンライン予約通知チャンネル（`private-schedule-notifications`）の認可ロジック。
 * routes/channels.php から呼ぶだけの薄いクラスにし、HTTP/ブロードキャスト経路を介さず
 * 直接ユニットテストできるようにしている（実際に `/broadcasting/auth` を叩くテストは
 * ブロードキャスタードライバーの実装差に左右されやすく壊れやすいため）。
 */
final class ScheduleNotificationChannel
{
    public static function authorize(User $user): bool
    {
        // 通知には顧客の氏名が含まれるため、管理画面と同じ条件を課す。
        $mfaPolicy = app(MfaPolicy::class);

        return $user->is_active !== false
            && $user->hasVerifiedEmail()
            && ! $mfaPolicy->needsSetup($user)
            && $user->can('reservations.view');
    }
}
