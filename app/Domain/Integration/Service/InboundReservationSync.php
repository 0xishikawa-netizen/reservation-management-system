<?php

declare(strict_types=1);

namespace App\Domain\Integration\Service;

use App\Domain\Integration\Dto\ExternalReservationData;
use App\Domain\Integration\Dto\InboundDecision;
use App\Domain\Integration\Enum\ConflictType;
use App\Domain\Integration\Enum\SyncDirection;
use App\Domain\Integration\Enum\SyncEventStatus;
use App\Domain\Integration\Enum\SyncOperation;
use App\Domain\Integration\IntegrationContext;
use App\Domain\Integration\Support\ExternalStatusMapper;
use App\Domain\Integration\Support\ReservationFingerprint;
use App\Domain\Reservation\RescheduleInput;
use App\Domain\Reservation\ReservationInput;
use App\Domain\Reservation\ReservationService;
use App\Enums\Reservation\PaymentMethod;
use App\Enums\Reservation\ReservationSource;
use App\Enums\Reservation\ReservationStatus;
use App\Exceptions\Reservation\SlotUnavailableException;
use App\Exceptions\Reservation\StaleReservationException;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\ReservationProviderMapping;
use App\Models\Service;
use App\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * 外部予約を検証し、対応付けと重複・競合の確認を経て取り込む。
 *
 * - 予約の制約を守るため、変更は必ず ReservationService を通す。
 * - 同じ外部予約の二重登録を防ぐため、外部予約 ID ごとにアドバイザリーロックの取得を試みる。
 * - 確定予約の時刻・担当の変更とキャンセルを自動反映する。完了、無断キャンセル、未知の状態は競合とする。
 * - 更新日時もバージョンもなく更新順を判定できない場合は、既存予約を自動更新しない。
 * - 取り込みによる変更を同じ連携先へ送り返さないよう IntegrationContext で判定する。
 * - 反映後に双方のハッシュが一致した場合のみ in_sync にする。
 */
final class InboundReservationSync
{
    private const AUTO_APPLICABLE = [
        ReservationStatus::Confirmed->value,
        ReservationStatus::Canceled->value,
    ];

    public function __construct(
        private readonly ReservationService $reservations,
        private readonly ReservationMappingRepository $mappings,
        private readonly ExternalStatusMapper $statusMapper,
        private readonly ConflictRecorder $conflicts,
        private readonly SyncEventRecorder $events,
        private readonly IntegrationContext $context,
    ) {}

    public function apply(ExternalReservationData $data): InboundDecision
    {
        $lock = 'rsv-inbound:'.substr(md5($data->provider.'|'.$data->externalReservationId), 0, 24);

        return $this->withAdvisoryLock($lock, fn (): InboundDecision => $this->context->applyingInbound(
            fn (): InboundDecision => $this->run($data),
        ));
    }

    private function run(ExternalReservationData $data): InboundDecision
    {
        $startedAt = CarbonImmutable::now();
        $correlationId = (string) Str::uuid();

        if ($data->endsAt->lessThanOrEqualTo($data->startsAt)) {
            $this->event($data, SyncOperation::Fetch, SyncEventStatus::Skipped, null, $correlationId, $startedAt, 'invalid_time');

            return new InboundDecision(InboundDecision::SKIPPED_UNSUPPORTED, null, null, 'invalid_time');
        }

        $mappedStatus = $this->statusMapper->map($data);
        $canonical = $mappedStatus?->value ?? 'unknown';
        $mapping = $this->mappings->findByExternal($data->provider, $data->externalReservationId);

        if ($mapping === null) {
            return $this->handleNew($data, $mappedStatus, $canonical, $correlationId, $startedAt);
        }

        return $this->handleExisting($data, $mapping, $mappedStatus, $canonical, $correlationId, $startedAt);
    }

    // 新規予約の取り込み

    private function handleNew(
        ExternalReservationData $data,
        ?ReservationStatus $mappedStatus,
        string $canonical,
        string $correlationId,
        CarbonImmutable $startedAt,
    ): InboundDecision {
        if ($mappedStatus === null) {
            return $this->conflict($data, null, ConflictType::UnsupportedState, null, $canonical, $correlationId, $startedAt, SyncOperation::Create);
        }

        if ($data->isCanceled) {
            $this->event($data, SyncOperation::Create, SyncEventStatus::NoOp, null, $correlationId, $startedAt);

            return new InboundDecision(InboundDecision::NO_OP);
        }

        // 利用権の消化に影響するため、来店完了と無断キャンセルは自動で取り込まない。
        if (! in_array($mappedStatus->value, self::AUTO_APPLICABLE, true)) {
            return $this->conflict($data, null, ConflictType::UnsupportedState, null, $canonical, $correlationId, $startedAt, SyncOperation::Create);
        }

        $service = $this->resolveService($data->serviceRef);
        $customerId = $this->resolveCustomerId($data->externalCustomerId);
        $staffId = $this->resolveStaffId($data->staffRef);

        // メニュー、顧客、指定された担当者のいずれかを特定できなければ、誤登録を防ぐため取り込まない。
        if ($service === null || $customerId === null || ($data->staffRef !== null && $staffId === null)) {
            return $this->conflict($data, null, ConflictType::MissingMapping, null, $canonical, $correlationId, $startedAt, SyncOperation::Create);
        }

        // 予約作成後、対応表の登録前に処理が止まった場合は既存の予約を探す。
        $orphan = Reservation::query()
            ->where('source', ReservationSource::External->value)
            ->where('customer_id', $customerId)
            ->where('service_id', $service->id)
            ->where('starts_at', $data->startsAt)
            ->whereDoesntHave('providerMappings', fn ($q) => $q->where('provider', $data->provider))
            ->first();

        if ($orphan !== null) {
            $mapping = $this->mappings->firstOrCreateForExternal($data->provider, $data->externalReservationId, (int) $orphan->id, $data->externalCustomerId);
            $this->finalizeMapping($mapping, $data, $orphan, $canonical);
            $this->event($data, SyncOperation::Create, SyncEventStatus::NoOp, (int) $orphan->id, $correlationId, $startedAt);

            return new InboundDecision(InboundDecision::NO_OP, (int) $orphan->id);
        }

        try {
            $reservation = DB::transaction(function () use ($data, $service, $customerId, $staffId, $canonical): Reservation {
                $reservation = $this->reservations->create(new ReservationInput(
                    customerId: $customerId,
                    serviceId: (int) $service->id,
                    staffId: $staffId,
                    boothId: null,
                    startsAt: $data->startsAt,
                    source: ReservationSource::External,
                    actorUserId: null,
                    notes: null,
                    adminContext: true,
                    paymentMethod: PaymentMethod::Onsite,
                ));

                $mapping = $this->mappings->firstOrCreateForExternal($data->provider, $data->externalReservationId, (int) $reservation->id, $data->externalCustomerId);
                $this->finalizeMapping($mapping, $data, $reservation, $canonical);

                return $reservation;
            });
        } catch (SlotUnavailableException) {
            return $this->conflict($data, null, ConflictType::DuplicateExternal, null, $canonical, $correlationId, $startedAt, SyncOperation::Create);
        }

        $this->event($data, SyncOperation::Create, SyncEventStatus::Succeeded, (int) $reservation->id, $correlationId, $startedAt);

        return new InboundDecision(InboundDecision::CREATE, (int) $reservation->id);
    }

    // 登録済みの予約の更新

    private function handleExisting(
        ExternalReservationData $data,
        ReservationProviderMapping $mapping,
        ?ReservationStatus $mappedStatus,
        string $canonical,
        string $correlationId,
        CarbonImmutable $startedAt,
    ): InboundDecision {
        $reservation = $mapping->reservation;

        if ($reservation === null) {
            return $this->conflict($data, null, ConflictType::MissingMapping, null, $canonical, $correlationId, $startedAt, SyncOperation::Update);
        }

        // 未知の状態を「変更なし」と見なさないよう、先に競合として扱う。
        if ($mappedStatus === null) {
            $this->markMapping($mapping, 'conflict');

            return $this->conflict($data, (int) $reservation->id, ConflictType::UnsupportedState, ReservationFingerprint::forReservation($reservation), $canonical, $correlationId, $startedAt, SyncOperation::Update);
        }

        // 保存済みの情報より古い更新は反映しない。
        if ($data->externalUpdatedAt !== null
            && $mapping->external_updated_at !== null
            && $data->externalUpdatedAt->lessThan(CarbonImmutable::parse($mapping->external_updated_at))) {
            $mapping->forceFill(['last_seen_at' => now()])->save();

            return new InboundDecision(InboundDecision::SKIPPED_STALE, (int) $reservation->id);
        }

        $externalFp = $data->fingerprint($canonical);

        // 変更がなければ最終確認時刻だけを更新し、イベントは発行しない。
        if ($mapping->fingerprint === $externalFp) {
            $mapping->forceFill(['last_seen_at' => now()])->save();

            return new InboundDecision(InboundDecision::NO_OP, (int) $reservation->id);
        }

        // 更新順が分からない場合は、既存の予約と異なる内容を自動反映しない。
        if (! $data->hasOrderingSignal()) {
            $this->markMapping($mapping, 'conflict');

            return $this->conflict($data, (int) $reservation->id, ConflictType::StatusChangedBoth, ReservationFingerprint::forReservation($reservation), $canonical, $correlationId, $startedAt, SyncOperation::Update, $externalFp);
        }

        $appFp = ReservationFingerprint::forReservation($reservation);
        $appChangedSinceSync = $mapping->fingerprint !== null && $appFp !== $mapping->fingerprint;

        if ($appChangedSinceSync) {
            $type = ($data->isCanceled || $reservation->status === ReservationStatus::Canceled)
                ? ConflictType::CancelVsUpdate
                : ConflictType::TimeChangedBoth;
            $this->markMapping($mapping, 'conflict');

            return $this->conflict($data, (int) $reservation->id, $type, $appFp, $canonical, $correlationId, $startedAt, SyncOperation::Update, $externalFp);
        }

        // 外部だけで変更された場合。
        if ($data->isCanceled) {
            if (in_array($reservation->status, [ReservationStatus::Canceled, ReservationStatus::Expired, ReservationStatus::NoShow], true)) {
                $this->finalizeMapping($mapping, $data, $reservation, $canonical);

                return new InboundDecision(InboundDecision::NO_OP, (int) $reservation->id);
            }

            $updated = $this->reservations->cancel($reservation, __('messages.integration.external_canceled_reason'), null);
            $this->finalizeMapping($mapping, $data, $updated, $canonical);
            $this->event($data, SyncOperation::Cancel, SyncEventStatus::Succeeded, (int) $reservation->id, $correlationId, $startedAt);

            return new InboundDecision(InboundDecision::CANCEL, (int) $reservation->id);
        }

        // 確定予約で自動反映できる変更は時刻と担当者に限る。
        if ($reservation->status !== ReservationStatus::Confirmed || ! in_array($mappedStatus->value, self::AUTO_APPLICABLE, true)) {
            $this->markMapping($mapping, 'conflict');

            return $this->conflict($data, (int) $reservation->id, ConflictType::StatusChangedBoth, $appFp, $canonical, $correlationId, $startedAt, SyncOperation::Update, $externalFp);
        }

        try {
            $updated = $this->reservations->reschedule(new RescheduleInput(
                reservationId: (int) $reservation->id,
                staffId: $this->resolveStaffId($data->staffRef) ?? $reservation->staff_id,
                boothId: $reservation->booth_id,
                startsAt: $data->startsAt,
                expectedVersion: (int) $reservation->version,
                actorUserId: null,
                adminContext: true,
                updateNotes: false,
                notes: null,
            ));
        } catch (StaleReservationException|ValidationException|SlotUnavailableException) {
            // 予約が同時に変更されたか、空き枠が埋まったため、再試行せず競合として扱う。
            $this->markMapping($mapping, 'conflict');

            return $this->conflict($data, (int) $reservation->id, ConflictType::TimeChangedBoth, $appFp, $canonical, $correlationId, $startedAt, SyncOperation::Update, $externalFp);
        }

        $this->finalizeMapping($mapping, $data, $updated, $canonical);
        $this->event($data, SyncOperation::Update, SyncEventStatus::Succeeded, (int) $reservation->id, $correlationId, $startedAt);

        return new InboundDecision(InboundDecision::UPDATE, (int) $reservation->id);
    }

    /**
     * 反映後に双方のハッシュが一致すれば in_sync にし、不一致なら差異と競合を記録する。
     */
    private function finalizeMapping(ReservationProviderMapping $mapping, ExternalReservationData $data, Reservation $reservation, string $canonical): void
    {
        $externalFp = $data->fingerprint($canonical);
        $appFp = ReservationFingerprint::forReservation($reservation->fresh() ?? $reservation);
        $synced = $appFp === $externalFp;

        $mapping->forceFill([
            'fingerprint' => $externalFp,
            'external_updated_at' => $data->externalUpdatedAt,
            'external_version' => $data->rawVersion,
            'last_synced_at' => now(),
            'last_seen_at' => now(),
            'external_customer_id' => $data->externalCustomerId ?? $mapping->external_customer_id,
            'sync_status' => $synced ? 'in_sync' : 'drift',
        ])->save();

        if (! $synced) {
            // メニューや所要時間、担当者などの違いを取り込みだけでは解消できなかった場合。
            $this->conflicts->open(
                $data->provider, (int) $reservation->id, ConflictType::TimeChangedBoth,
                $appFp, $externalFp, $data->maskedExternalId(), $data->refHash(),
            );
        }
    }

    private function markMapping(ReservationProviderMapping $mapping, string $status): void
    {
        $mapping->forceFill(['sync_status' => $status, 'last_seen_at' => now()])->save();
    }

    private function conflict(
        ExternalReservationData $data,
        ?int $reservationId,
        ConflictType $type,
        ?string $appFp,
        string $canonical,
        string $correlationId,
        CarbonImmutable $startedAt,
        SyncOperation $operation,
        ?string $externalFp = null,
    ): InboundDecision {
        $this->conflicts->open(
            $data->provider, $reservationId, $type,
            $appFp, $externalFp ?? $data->fingerprint($canonical),
            $data->maskedExternalId(), $data->refHash(),
        );
        $this->event($data, $operation, SyncEventStatus::Conflict, $reservationId, $correlationId, $startedAt);

        return new InboundDecision(InboundDecision::CONFLICT, $reservationId, $type->value);
    }

    private function resolveService(?string $ref): ?Service
    {
        return $ref !== null && ctype_digit($ref) ? Service::query()->find((int) $ref) : null;
    }

    private function resolveStaffId(?string $ref): ?int
    {
        return $ref !== null && ctype_digit($ref) ? Staff::query()->where('user_id', (int) $ref)->value('user_id') : null;
    }

    private function resolveCustomerId(?string $ref): ?int
    {
        return $ref !== null && ctype_digit($ref) ? Customer::query()->where('user_id', (int) $ref)->value('user_id') : null;
    }

    private function event(
        ExternalReservationData $data,
        SyncOperation $operation,
        SyncEventStatus $status,
        ?int $reservationId,
        string $correlationId,
        CarbonImmutable $startedAt,
        ?string $code = null,
    ): void {
        $this->events->record(
            provider: $data->provider,
            direction: SyncDirection::Inbound,
            operation: $operation,
            status: $status,
            reservationId: $reservationId,
            externalId: $data->externalReservationId,
            correlationId: $correlationId,
            safeErrorCode: $code,
            startedAt: $startedAt,
        );
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $fn
     * @return T
     */
    private function withAdvisoryLock(string $name, \Closure $fn): mixed
    {
        $connection = DB::connection();

        if ($connection->getDriverName() !== 'mysql') {
            return $fn();
        }

        $got = (int) $connection->selectOne('SELECT GET_LOCK(?, 10) AS l', [$name])->l;

        if ($got !== 1) {
            // ロックを取得できない場合も処理を続ける。重複登録は DB の一意制約で防ぐ。
            return $fn();
        }

        try {
            return $fn();
        } finally {
            $connection->statement('SELECT RELEASE_LOCK(?)', [$name]);
        }
    }
}
