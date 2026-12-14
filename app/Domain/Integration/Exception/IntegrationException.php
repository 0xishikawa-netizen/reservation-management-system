<?php

declare(strict_types=1);

namespace App\Domain\Integration\Exception;

use App\Domain\Integration\Enum\ErrorCategory;
use RuntimeException;

/**
 * 外部のエラーを画面や監査記録、ログにそのまま出さないため、
 * 連携先固有の例外はこの基底クラスを継承した例外に変換する。
 */
abstract class IntegrationException extends RuntimeException
{
    abstract public function category(): ErrorCategory;

    /** ログやイベントに記録できる短いコード。個人情報や秘密情報を含めない。 */
    public function safeCode(): string
    {
        return class_basename(static::class);
    }
}
