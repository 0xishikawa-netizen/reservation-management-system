<?php

declare(strict_types=1);

namespace App\Domain\Integration\Dto;

use App\Domain\Integration\Enum\SyncOperation;
use Carbon\CarbonImmutable;

/**
 * 外部サービスに送る予約操作 1 件分の共通データ。
 * 個人情報は含めない。顧客名などが必要になった場合は、送信前にマスクの方針を決める。
 */
final readonly class OutboundReservationCommand
{
    public function __construct(
        public SyncOperation $operation,
        public int $reservationId,
        public string $idempotencyKey,
        public string $correlationId,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
        public string $appStatus,
        public ?string $serviceRef = null,
        public ?string $staffRef = null,
        public ?string $cancelReason = null,
    ) {}
}
