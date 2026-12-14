<?php

declare(strict_types=1);

namespace App\Domain\Membership;

use App\Enums\Membership\MembershipNoShowPolicy;
use App\Enums\Membership\MembershipReservationUsageStatus;
use App\Enums\Membership\MembershipStatus;
use App\Enums\Membership\MembershipUsageType;
use App\Exceptions\Membership\InsufficientMembershipBalanceException;
use App\Models\Membership;
use App\Models\MembershipReservationUsage;
use App\Models\Reservation;
use App\Support\Audit\AuditLogger;
use App\Support\Business\BusinessTime;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

/**
 * 予約ごとの利用権の確保・解放・消化・無断キャンセル処理は、再実行しても残数が重複して変わらないようにする。
 * ReservationService のトランザクション内で呼び出すため、ここでは Stripe と通信しない。
 */
final class MembershipReservationService
{
    public function __construct(
        private readonly MembershipLedgerService $ledger,
        private readonly MembershipPolicyResolver $policy,
        private readonly AuditLogger $auditLogger,
        private readonly BusinessTime $businessTime,
    ) {}

    /**
     * 予約時に当期の利用権を 1 回分確保し、対象期間と無断キャンセル時の扱いを記録する。
     */
    public function reserve(Reservation $reservation, ?Authenticatable $actor = null): MembershipReservationUsage
    {
        $existing = $this->usageFor($reservation);

        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($reservation, $actor): MembershipReservationUsage {
            $membership = Membership::query()
                ->where('customer_id', $reservation->customer_id)
                ->bookable()
                ->lockForUpdate()
                ->first();

            if ($membership === null) {
                throw new InsufficientMembershipBalanceException(__('messages.membership.none_available'));
            }

            $this->assertWithinPeriod($membership, $reservation->starts_at);

            $period = $this->ledger->currentPeriod($membership);

            $this->ledger->append(
                membership: $membership,
                type: MembershipUsageType::Reserve,
                delta: -1,
                dedupeKey: "reserve:{$reservation->id}",
                periodStart: $period,
                reservationId: (int) $reservation->id,
            );

            $usage = MembershipReservationUsage::query()->create([
                'reservation_id' => $reservation->id,
                'membership_id' => $membership->id,
                'period_start' => $period,
                'no_show_policy' => $this->policy->noShowPolicy(),
                'status' => MembershipReservationUsageStatus::Reserved,
                'reserved_at' => now(),
            ]);

            $this->auditLogger->log(
                'membership.reserved',
                $usage,
                "利用権 RESERVE 予約#{$reservation->id} membership#{$membership->id}（期 {$period}）",
                $actor,
            );

            return $usage;
        });
    }

    /**
     * 日時変更の前に、利用中の会員権が変更先の日付でも使えることを確認する。
     * 呼び出し側の transaction 内で使う。
     */
    public function assertUsableOn(Reservation $reservation, CarbonInterface $startsAt): void
    {
        $usage = $this->usageFor($reservation);

        if ($usage === null || $usage->status !== MembershipReservationUsageStatus::Reserved) {
            return;
        }

        $membership = Membership::query()->whereKey($usage->membership_id)->lockForUpdate()->firstOrFail();
        if (! $membership->status->isBookable()) {
            throw new InsufficientMembershipBalanceException(__('messages.membership.none_available'));
        }

        $this->assertWithinPeriod($membership, $startsAt);
    }

    /**
     * canceling（当期末で終了予定）は current_period_end までしか使えない。
     * subscription.deleted webhook の遅延・欠落で canceling のまま期末を越えても予約させない。
     */
    private function assertWithinPeriod(Membership $membership, CarbonInterface $startsAt): void
    {
        if ($membership->status !== MembershipStatus::Canceling || $membership->current_period_end === null) {
            return;
        }

        $periodEnd = $membership->current_period_end->toDateString();
        $today = $this->businessTime->businessDate()->toDateString();
        $reservationDate = $this->businessTime->businessDate($startsAt)->toDateString();

        if ($today > $periodEnd || $reservationDate > $periodEnd) {
            throw new InsufficientMembershipBalanceException(__('messages.membership.expired'));
        }
    }

    /**
     * キャンセル / no_show(restore) 共通。RELEASE +1。
     * 予約時の期がすでに終了済みなら、同一 transaction で ADJUST -1 を旧期へ追加し
     * 「期限切れ権利の復活」を防ぐ（現在期の残数は増やさない）。
     */
    public function release(Reservation $reservation, ?Authenticatable $actor = null): void
    {
        $usage = $this->usageFor($reservation);

        if ($usage === null || $usage->status !== MembershipReservationUsageStatus::Reserved) {
            return;
        }

        DB::transaction(function () use ($reservation, $usage, $actor): void {
            $membership = Membership::query()->whereKey($usage->membership_id)->lockForUpdate()->firstOrFail();
            $reservedPeriod = $usage->period_start->toDateString();

            $this->ledger->append(
                membership: $membership,
                type: MembershipUsageType::Release,
                delta: 1,
                dedupeKey: "release:{$reservation->id}",
                periodStart: $reservedPeriod,
                reservationId: (int) $reservation->id,
            );

            if ($this->reservedPeriodHasEnded($membership, $reservedPeriod)) {
                $this->ledger->append(
                    membership: $membership,
                    type: MembershipUsageType::Adjust,
                    delta: -1,
                    dedupeKey: "mbr-expire:{$reservation->id}",
                    periodStart: $reservedPeriod,
                    reason: __('messages.membership.cross_period_expiration_offset'),
                    reservationId: (int) $reservation->id,
                );
            }

            $usage->update([
                'status' => MembershipReservationUsageStatus::Released,
                'released_at' => now(),
            ]);

            $this->auditLogger->log(
                'membership.released',
                $usage,
                "利用権 RELEASE 予約#{$reservation->id} membership#{$membership->id}",
                $actor,
            );
        });
    }

    /**
     * completed / no_show(consume) 共通。RELEASE +1 → CONSUME -1（available 増減ゼロ・二重減算なし）。
     */
    public function consume(Reservation $reservation, ?Authenticatable $actor = null): void
    {
        $usage = $this->usageFor($reservation);

        if ($usage === null || in_array($usage->status, [
            MembershipReservationUsageStatus::Released,
            MembershipReservationUsageStatus::Consumed,
        ], true)) {
            return;
        }

        DB::transaction(function () use ($reservation, $usage, $actor): void {
            $membership = Membership::query()->whereKey($usage->membership_id)->lockForUpdate()->firstOrFail();
            $reservedPeriod = $usage->period_start->toDateString();

            $this->ledger->append(
                membership: $membership,
                type: MembershipUsageType::Release,
                delta: 1,
                dedupeKey: "release:{$reservation->id}",
                periodStart: $reservedPeriod,
                reservationId: (int) $reservation->id,
            );
            $this->ledger->append(
                membership: $membership,
                type: MembershipUsageType::Consume,
                delta: -1,
                dedupeKey: "consume:{$reservation->id}",
                periodStart: $reservedPeriod,
                reservationId: (int) $reservation->id,
            );

            $usage->update([
                'status' => MembershipReservationUsageStatus::Consumed,
                'consumed_at' => now(),
                'released_at' => $usage->released_at ?? now(),
            ]);

            $this->auditLogger->log(
                'membership.consumed',
                $usage,
                "利用権 CONSUME 予約#{$reservation->id} membership#{$membership->id}",
                $actor,
            );
        });
    }

    /**
     * no_show。RESERVE 時に snapshot した usage.no_show_policy で分岐（設定変更を既存予約へ遡及しない）。
     */
    public function handleNoShow(Reservation $reservation, ?Authenticatable $actor = null): void
    {
        $usage = $this->usageFor($reservation);

        if ($usage === null) {
            return;
        }

        match ($usage->no_show_policy) {
            MembershipNoShowPolicy::Restore => $this->release($reservation, $actor),
            MembershipNoShowPolicy::Consume => $this->consume($reservation, $actor),
        };
    }

    private function usageFor(Reservation $reservation): ?MembershipReservationUsage
    {
        return MembershipReservationUsage::query()
            ->where('reservation_id', $reservation->id)
            ->first();
    }

    private function reservedPeriodHasEnded(Membership $membership, string $reservedPeriod): bool
    {
        $current = $membership->current_period_start;

        if ($current === null) {
            return false;
        }

        return $current->toDateString() > $reservedPeriod;
    }
}
