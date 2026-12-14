<?php

declare(strict_types=1);

namespace App\Domain\Integration\Dto;

use App\Domain\Integration\Enum\ProviderCapability;
use App\Domain\Integration\Exception\UnsupportedProviderOperationException;

/**
 * 外部予約サービスが対応する機能の一覧。
 * 操作の可否はサービス名に依存させず、この一覧から判定する。
 */
final class ProviderCapabilities
{
    /** @var array<string, true> */
    private array $set = [];

    public function __construct(ProviderCapability ...$capabilities)
    {
        foreach ($capabilities as $capability) {
            $this->set[$capability->value] = true;
        }
    }

    public static function none(): self
    {
        return new self;
    }

    public function has(ProviderCapability $capability): bool
    {
        return isset($this->set[$capability->value]);
    }

    public function assert(ProviderCapability $capability): void
    {
        if (! $this->has($capability)) {
            throw new UnsupportedProviderOperationException(
                "この Provider は [{$capability->value}] に対応していません。",
            );
        }
    }

    /** @return list<string> */
    public function toArray(): array
    {
        return array_keys($this->set);
    }
}
