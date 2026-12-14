<?php

declare(strict_types=1);

namespace App\Domain\Integration\Contracts;

use App\Domain\Integration\Dto\ExternalReservationData;
use App\Domain\Integration\Dto\FetchWindow;
use App\Domain\Integration\Dto\OutboundReservationCommand;
use App\Domain\Integration\Dto\ProviderCapabilities;
use App\Domain\Integration\Dto\ProviderHealth;
use App\Domain\Integration\Dto\ProviderRef;

/**
 * 外部予約サービスとの通信だけを担う。予約の状態管理や業務上の制約は呼び出し側で扱う。
 *
 * 各連携先は対応する操作を capabilities() で示す。
 * 未対応の操作が呼ばれると AbstractReservationProvider が UnsupportedProviderOperationException を投げる。
 * 連携先固有の例外は IntegrationException またはその派生クラスに変換してから呼び出し側に渡す。
 */
interface ReservationProvider
{
    public function key(): string;

    public function capabilities(): ProviderCapabilities;

    public function healthCheck(): ProviderHealth;

    /**
     * @return iterable<ExternalReservationData>
     */
    public function fetchReservations(FetchWindow $window): iterable;

    public function createReservation(OutboundReservationCommand $command): ProviderRef;

    public function updateReservation(string $externalId, OutboundReservationCommand $command): ProviderRef;

    public function cancelReservation(string $externalId, OutboundReservationCommand $command): void;
}
