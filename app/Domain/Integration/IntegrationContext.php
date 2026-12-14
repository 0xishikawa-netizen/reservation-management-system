<?php

declare(strict_types=1);

namespace App\Domain\Integration;

use Closure;

/**
 * 外部予約の取込中かどうかをコンテナ内で共有する。
 * ReservationService による変更を同じ連携先へ送り返さないよう、
 * 予約の作成元だけに頼らず、今回の変更が取り込みによるものかを判定する。
 */
final class IntegrationContext
{
    private bool $applyingInbound = false;

    public function isApplyingInbound(): bool
    {
        return $this->applyingInbound;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $fn
     * @return T
     */
    public function applyingInbound(Closure $fn): mixed
    {
        $previous = $this->applyingInbound;
        $this->applyingInbound = true;

        try {
            return $fn();
        } finally {
            $this->applyingInbound = $previous;
        }
    }
}
