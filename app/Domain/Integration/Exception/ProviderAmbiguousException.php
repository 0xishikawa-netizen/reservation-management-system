<?php

declare(strict_types=1);

namespace App\Domain\Integration\Exception;

use App\Domain\Integration\Enum\ErrorCategory;

/**
 * 送信後に応答を受信できず、処理結果が不明な場合の例外。
 * 成功している可能性があるため、同じ冪等キーでの再試行や照合で結果を確認する。
 */
final class ProviderAmbiguousException extends IntegrationException
{
    public function category(): ErrorCategory
    {
        return ErrorCategory::Ambiguous;
    }
}
