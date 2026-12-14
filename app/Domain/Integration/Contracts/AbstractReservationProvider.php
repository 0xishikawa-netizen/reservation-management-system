<?php

declare(strict_types=1);

namespace App\Domain\Integration\Contracts;

use App\Domain\Integration\Dto\ExternalReservationData;
use App\Domain\Integration\Dto\FetchWindow;
use App\Domain\Integration\Dto\OutboundReservationCommand;
use App\Domain\Integration\Dto\ProviderRef;
use App\Domain\Integration\Enum\ProviderCapability;

/**
 * 連携先が対応する操作かどうかを共通の処理で判定する。各実装は do*() だけを定義する。
 * 未対応の操作はここで拒否し、業務ロジックに連携先ごとの分岐を持ち込まない。
 */
abstract class AbstractReservationProvider implements ReservationProvider
{
    public function fetchReservations(FetchWindow $window): iterable
    {
        $this->capabilities()->assert(ProviderCapability::ReadReservations);

        return $this->doFetchReservations($window);
    }

    public function createReservation(OutboundReservationCommand $command): ProviderRef
    {
        $this->capabilities()->assert(ProviderCapability::CreateReservations);

        return $this->doCreateReservation($command);
    }

    public function updateReservation(string $externalId, OutboundReservationCommand $command): ProviderRef
    {
        $this->capabilities()->assert(ProviderCapability::UpdateReservations);

        return $this->doUpdateReservation($externalId, $command);
    }

    public function cancelReservation(string $externalId, OutboundReservationCommand $command): void
    {
        $this->capabilities()->assert(ProviderCapability::CancelReservations);

        $this->doCancelReservation($externalId, $command);
    }

    /** @return iterable<ExternalReservationData> */
    abstract protected function doFetchReservations(FetchWindow $window): iterable;

    abstract protected function doCreateReservation(OutboundReservationCommand $command): ProviderRef;

    abstract protected function doUpdateReservation(string $externalId, OutboundReservationCommand $command): ProviderRef;

    abstract protected function doCancelReservation(string $externalId, OutboundReservationCommand $command): void;
}
