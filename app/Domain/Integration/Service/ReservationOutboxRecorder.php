<?php

declare(strict_types=1);

namespace App\Domain\Integration\Service;

use App\Domain\Integration\Enum\ProviderCapability;
use App\Domain\Integration\Enum\SyncOperation;
use App\Domain\Integration\IntegrationContext;
use App\Domain\Integration\ProviderResolver;
use App\Enums\Reservation\ReservationSource;
use App\Models\Reservation;
use App\Models\ReservationSyncOutbox;
use Illuminate\Support\Str;

/**
 * 予約の更新と同じトランザクションで、外部への送信待ちデータを記録する。
 *
 * - 連携先や送信機能が無効な場合、または連携先が操作に対応していない場合は記録しない。
 * - ReservationService は操作を渡すだけにし、連携先ごとの判定はここに集める。
 * - 冪等キーの形式は rsv-out:{op}:{reservation_id}:{seq}。同じ操作の再試行では行とキーを再利用する。
 *     予約を再度変更したときなど、別の操作には新しい連番を割り当てる。
 */
final class ReservationOutboxRecorder
{
    private const CAPABILITY = [
        'create' => ProviderCapability::CreateReservations,
        'update' => ProviderCapability::UpdateReservations,
        'cancel' => ProviderCapability::CancelReservations,
    ];

    public function __construct(
        private readonly ProviderResolver $resolver,
        private readonly IntegrationContext $context,
    ) {}

    public function record(Reservation $reservation, SyncOperation $operation): ?ReservationSyncOutbox
    {
        if (! (bool) config('reservation_integration.outbox.enabled', true)) {
            return null;
        }

        // 取り込みによる変更を同じ連携先へ送り返すと同期が繰り返されるため、送信しない。
        if ($this->context->isApplyingInbound()) {
            return null;
        }

        // 取り込み処理の外で変更した場合も、外部由来の予約は送り返さない。
        if ($reservation->source === ReservationSource::External) {
            return null;
        }

        if (! $this->resolver->hasActive()) {
            return null;
        }

        $provider = $this->resolver->active();
        $capability = self::CAPABILITY[$operation->value] ?? null;

        if ($capability === null || ! $provider->capabilities()->has($capability)) {
            return null;
        }

        $seq = ReservationSyncOutbox::query()
            ->where('reservation_id', $reservation->id)
            ->where('operation', $operation->value)
            ->count() + 1;

        return ReservationSyncOutbox::query()->create([
            'provider' => $provider->key(),
            'reservation_id' => $reservation->id,
            'operation' => $operation,
            'idempotency_key' => "rsv-out:{$operation->value}:{$reservation->id}:{$seq}",
            'payload_json' => [
                'starts_at' => $reservation->starts_at?->toIso8601String(),
                'ends_at' => $reservation->ends_at?->toIso8601String(),
                'status' => $reservation->status?->value,
                'service_id' => $reservation->service_id,
                'staff_id' => $reservation->staff_id,
            ],
            'status' => 'pending',
            'attempts' => 0,
            'available_at' => now(),
            'correlation_id' => (string) Str::uuid(),
        ]);
    }
}
