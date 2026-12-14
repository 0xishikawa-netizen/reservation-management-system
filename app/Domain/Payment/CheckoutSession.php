<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use App\Models\Payment;

/**
 * 顧客の決済画面へ渡す最小限の情報。
 *
 * client_secret はこのセッションを通じてのみ渡し、DB やログに残さない。
 */
final readonly class CheckoutSession
{
    public function __construct(
        public Payment $payment,
        public ?string $clientSecret,
    ) {}
}
