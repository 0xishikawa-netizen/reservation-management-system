<?php

declare(strict_types=1);

namespace App\Domain\Auth\Sms;

/**
 * SMS 送信の共通インターフェース。
 *
 * 配信サービス固有の処理をコントローラーや業務ロジックに持ち込まない。
 * 配信サービスは未契約のため、ログ用とテスト用の実装だけを提供する。
 */
interface SmsSender
{
    /**
     * @param  string  $phone  E.164 もしくは国内表記の平文電話番号（**保存・ログ出力しない**）
     * @param  string  $message  本文（OTP を含みうる。**ログ出力しない**）
     */
    public function send(string $phone, string $message): void;
}
