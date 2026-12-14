<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Payment\Webhook\StripeWebhookProcessor;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

/**
 * Stripe の Webhook を受信する。
 *
 * - 署名検証必須。検証できないリクエストは一切処理しない。
 * - 攻撃的な rate limit は掛けない（Stripe の正常な retry を阻害しないため）。
 * - 失敗時は 500 を返して Stripe に再送させる。再送は event.id の UNIQUE で無害化される。
 */
class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, StripeWebhookProcessor $processor): Response
    {
        $secret = trim((string) config('stripe.webhook_secret'));

        // 公開しているサンプル値は秘密として扱えないため、未設定と同じに扱う。
        if ($secret === '' || $secret === 'whsec_test_xxx') {
            // 署名検証できない構成で受け付けてはいけない。
            return response('webhook secret not configured', 500);
        }

        try {
            $event = Webhook::constructEvent(
                $request->getContent(),
                (string) $request->header('Stripe-Signature'),
                $secret,
            );
        } catch (SignatureVerificationException|UnexpectedValueException) {
            // 署名不一致・不正な payload。詳細はログにも残さない。
            return response('invalid signature', 400);
        }

        $result = $processor->process($event->toArray());

        // failed のみ再送させる。duplicate / ignored / processed は 200 で完了扱い。
        return response($result, $result === 'failed' ? 500 : 200);
    }
}
