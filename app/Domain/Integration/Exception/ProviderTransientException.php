<?php

declare(strict_types=1);

namespace App\Domain\Integration\Exception;

use App\Domain\Integration\Enum\ErrorCategory;

/** タイムアウト、一時的な通信障害、HTTP 429 や 5xx など、再試行できるエラー。 */
final class ProviderTransientException extends IntegrationException
{
    public function category(): ErrorCategory
    {
        return ErrorCategory::Retryable;
    }
}
