<?php

declare(strict_types=1);

namespace App\Domain\Integration\Support;

use App\Models\Reservation;

/**
 * 外部予約との照合に使うハッシュ。ExternalReservationData::fingerprint() と同じ形式にする。
 * 開始時刻・メニュー・担当者・予約状態を比較する。所要時間から再計算する終了時刻は含めない。
 */
final class ReservationFingerprint
{
    public static function forReservation(Reservation $reservation): string
    {
        $status = $reservation->status->value;
        $canceledLike = in_array($status, ['canceled', 'expired'], true);

        return hash('sha256', implode('|', [
            $reservation->starts_at?->utc()->format('YmdHis') ?? '',
            (string) $reservation->service_id,
            (string) ($reservation->staff_id ?? ''),
            $canceledLike ? 'canceled' : $status,
        ]));
    }
}
