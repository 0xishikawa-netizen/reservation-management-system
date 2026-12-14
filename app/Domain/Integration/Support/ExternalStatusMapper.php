<?php

declare(strict_types=1);

namespace App\Domain\Integration\Support;

use App\Domain\Integration\Dto\ExternalReservationData;
use App\Enums\Reservation\ReservationStatus;

/**
 * 外部サービスの状態を ReservationStatus に変換する。
 * 未知の状態は null を返し、呼び出し側で未対応の状態による競合として扱う。
 * 連携先ごとの対応表はここに集め、業務ロジックに持ち込まない。
 */
final class ExternalStatusMapper
{
    /** 模擬サービスでも使う共通の状態名。 */
    private const COMMON = [
        'confirmed' => ReservationStatus::Confirmed,
        'booked' => ReservationStatus::Confirmed,
        'reserved' => ReservationStatus::Confirmed,
        'completed' => ReservationStatus::Completed,
        'attended' => ReservationStatus::Completed,
        'no_show' => ReservationStatus::NoShow,
        'noshow' => ReservationStatus::NoShow,
        'canceled' => ReservationStatus::Canceled,
        'cancelled' => ReservationStatus::Canceled,
    ];

    public function map(ExternalReservationData $data): ?ReservationStatus
    {
        if ($data->isCanceled) {
            return ReservationStatus::Canceled;
        }

        $key = strtolower(trim($data->externalStatus));

        return self::COMMON[$key] ?? self::providerSpecific($data->provider, $key);
    }

    private function providerSpecific(string $provider, string $status): ?ReservationStatus
    {
        return null;
    }
}
