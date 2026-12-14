<?php

declare(strict_types=1);

namespace App\Domain\Integration\Dto;

use Carbon\CarbonImmutable;

/**
 * 連携先ごとの形式の違いを吸収した取込用の予約データ。
 *
 * - 応答全体を DB に保存せず、個人情報は必要最小限にする。連絡先はあらかじめマスクする。
 * - externalStatus は受信した値を保持し、ExternalStatusMapper で予約状態に変換する。
 * - 比較用のハッシュには変換後の状態を使う。終了時刻はメニューの所要時間から再計算するため、
 *     外部の値と直接比較できず、ハッシュに含めない。
 */
final readonly class ExternalReservationData
{
    public function __construct(
        public string $provider,
        public string $externalReservationId,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
        public string $externalStatus,
        public bool $isCanceled,
        public ?string $externalCustomerId = null,
        public ?string $serviceRef = null,
        public ?string $staffRef = null,
        public ?CarbonImmutable $externalUpdatedAt = null,
        public ?string $rawVersion = null,
    ) {}

    /**
     * 開始時刻・メニュー・担当者・変換後の状態からハッシュを計算する。連携先の識別子は含めない。
     * 状態には ExternalStatusMapper が返す ReservationStatus の値を使い、不明なら unknown とする。
     */
    public function fingerprint(string $canonicalStatus = 'unknown'): string
    {
        return hash('sha256', implode('|', [
            $this->startsAt->utc()->format('YmdHis'),
            (string) $this->serviceRef,
            (string) $this->staffRef,
            $this->isCanceled ? 'canceled' : $canonicalStatus,
        ]));
    }

    /** 更新の前後を判定できるか。判定できない場合は既存の予約を自動更新しない。 */
    public function hasOrderingSignal(): bool
    {
        return $this->externalUpdatedAt !== null || $this->rawVersion !== null;
    }

    public function maskedExternalId(): ?string
    {
        return ProviderRef::mask($this->externalReservationId);
    }

    /** 表示用にマスクした ID の末尾が同じでも区別できるよう、連携先と ID 全体をハッシュ化する。 */
    public function refHash(): string
    {
        return hash('sha256', $this->provider.'|'.$this->externalReservationId);
    }
}
