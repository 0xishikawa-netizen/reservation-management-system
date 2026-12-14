<?php

declare(strict_types=1);

namespace App\Domain\Integration\Enum;

enum ErrorCategory: string
{
    case Retryable = 'retryable';         // タイムアウト、一時的な通信障害、HTTP 429 や 5xx など
    case NonRetryable = 'non_retryable';  // リクエストの不備や対応付けできないデータ
    case Unsupported = 'unsupported';     // 連携先が対応していない操作
    case ConfigError = 'config_error';    // 認証設定不備 / 未設定
    case Ambiguous = 'ambiguous';         // 応答を受信できず、処理に成功した可能性がある。
}
