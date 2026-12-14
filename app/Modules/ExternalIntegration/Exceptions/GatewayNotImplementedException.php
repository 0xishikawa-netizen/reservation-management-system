<?php

declare(strict_types=1);

namespace App\Modules\ExternalIntegration\Exceptions;

use RuntimeException;

class GatewayNotImplementedException extends RuntimeException
{
    // 未実装の外部ゲートウェイが選択されたことを通知する。
}
