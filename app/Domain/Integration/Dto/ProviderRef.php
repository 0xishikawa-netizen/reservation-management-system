<?php

declare(strict_types=1);

namespace App\Domain\Integration\Dto;

/**
 * 外部予約 ID はサービス内でのみ一意なので、連携先と組み合わせて識別する。
 */
final readonly class ProviderRef
{
    public function __construct(
        public string $provider,
        public string $externalReservationId,
        public ?string $externalUpdatedAt = null, // Y-m-d H:i:s（あれば）
    ) {}

    /** ログやイベントに記録する ID は末尾 4 文字だけを表示する。 */
    public function maskedId(): string
    {
        return self::mask($this->externalReservationId);
    }

    public static function mask(?string $id): ?string
    {
        if ($id === null || $id === '') {
            return null;
        }

        return strlen($id) <= 4 ? str_repeat('*', strlen($id)) : '****'.substr($id, -4);
    }
}
