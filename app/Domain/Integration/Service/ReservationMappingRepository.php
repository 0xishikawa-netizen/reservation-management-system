<?php

declare(strict_types=1);

namespace App\Domain\Integration\Service;

use App\Domain\Integration\Exception\ProviderPermanentException;
use App\Models\ReservationProviderMapping;
use Illuminate\Database\QueryException;

/**
 * 並行した取り込みや再試行で予約の対応関係が重複しないよう、
 * 連携先ごとに外部予約 ID と予約 ID のそれぞれに一意制約を設ける。
 */
final class ReservationMappingRepository
{
    public function findByExternal(string $provider, string $externalId): ?ReservationProviderMapping
    {
        return ReservationProviderMapping::query()
            ->where('provider', $provider)
            ->where('external_reservation_id', $externalId)
            ->first();
    }

    public function findByReservation(string $provider, int $reservationId): ?ReservationProviderMapping
    {
        return ReservationProviderMapping::query()
            ->where('provider', $provider)
            ->where('reservation_id', $reservationId)
            ->first();
    }

    /**
     * 外部予約との対応を登録する。同時登録で一意制約に違反した場合は既存の対応を取得する。
     */
    public function firstOrCreateForExternal(
        string $provider,
        string $externalId,
        int $reservationId,
        ?string $externalCustomerId = null,
    ): ReservationProviderMapping {
        $existing = $this->findByExternal($provider, $externalId);

        if ($existing !== null) {
            if ((int) $existing->reservation_id !== $reservationId) {
                // 別の処理が先に登録したため、呼び出し側でトランザクションを取り消して二重予約を防ぐ。
                throw new ProviderPermanentException(
                    "external {$provider}:{$externalId} は既に別予約に mapping 済みです。",
                );
            }

            return $existing;
        }

        try {
            return ReservationProviderMapping::query()->create([
                'provider' => $provider,
                'reservation_id' => $reservationId,
                'external_reservation_id' => $externalId,
                'external_customer_id' => $externalCustomerId,
                'sync_status' => 'in_sync',
                'last_seen_at' => now(),
            ]);
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }

            // 外部予約 ID または予約 ID が重複した場合は、先に登録された対応を使う。
            return $this->findByExternal($provider, $externalId)
                ?? $this->findByReservation($provider, $reservationId)
                ?? throw $exception;
        }
    }
}
