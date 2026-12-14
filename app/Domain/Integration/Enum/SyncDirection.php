<?php

declare(strict_types=1);

namespace App\Domain\Integration\Enum;

enum SyncDirection: string
{
    case Inbound = 'inbound';   // 外部から予約を取り込む
    case Outbound = 'outbound'; // 外部へ予約を送信する
}
