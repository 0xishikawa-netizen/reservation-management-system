<?php

declare(strict_types=1);

namespace App\Domain\Integration\Exception;

use App\Domain\Integration\Enum\ErrorCategory;

/** リクエストの不備や対応付けの失敗など、同じ内容で再試行しても解決しないエラー。 */
final class ProviderPermanentException extends IntegrationException
{
    public function category(): ErrorCategory
    {
        return ErrorCategory::NonRetryable;
    }
}
