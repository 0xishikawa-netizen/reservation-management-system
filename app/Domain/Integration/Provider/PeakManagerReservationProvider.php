<?php

declare(strict_types=1);

namespace App\Domain\Integration\Provider;

use App\Domain\Integration\Contracts\AbstractReservationProvider;
use App\Domain\Integration\Dto\FetchWindow;
use App\Domain\Integration\Dto\OutboundReservationCommand;
use App\Domain\Integration\Dto\ProviderCapabilities;
use App\Domain\Integration\Dto\ProviderHealth;
use App\Domain\Integration\Dto\ProviderRef;
use App\Domain\Integration\Exception\ProviderConfigurationException;

/**
 * 外部 API の利用可否や認証方法、通信仕様が未確定のため、
 * すべての操作を未対応とし、外部に接続せずに未設定として扱う。
 */
final class PeakManagerReservationProvider extends AbstractReservationProvider
{
    public function key(): string
    {
        return 'peak_manager';
    }

    public function capabilities(): ProviderCapabilities
    {
        return ProviderCapabilities::none();
    }

    public function healthCheck(): ProviderHealth
    {
        return ProviderHealth::unconfigured('Peak Manager の実 API 仕様が未確定です（Phase 10）。');
    }

    protected function doFetchReservations(FetchWindow $window): iterable
    {
        throw $this->notImplemented();
    }

    protected function doCreateReservation(OutboundReservationCommand $command): ProviderRef
    {
        throw $this->notImplemented();
    }

    protected function doUpdateReservation(string $externalId, OutboundReservationCommand $command): ProviderRef
    {
        throw $this->notImplemented();
    }

    protected function doCancelReservation(string $externalId, OutboundReservationCommand $command): void
    {
        throw $this->notImplemented();
    }

    private function notImplemented(): ProviderConfigurationException
    {
        return new ProviderConfigurationException('Peak Manager 連携は Phase 10 で実装予定です。');
    }
}
