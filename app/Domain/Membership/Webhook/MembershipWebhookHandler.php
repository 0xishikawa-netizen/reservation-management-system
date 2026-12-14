<?php

declare(strict_types=1);

namespace App\Domain\Membership\Webhook;

use App\Domain\Membership\MembershipBillingService;
use App\Domain\Membership\MembershipSubscriptionService;
use App\Models\Membership;
use Illuminate\Support\Facades\DB;

/**
 * invoice.* / customer.subscription.* を Membership へ反映する。
 *
 * - イベントは対象の契約を特定するためだけに使う。
 *     更新は Stripe の最新情報を取得する syncFromStripe や recordInvoicePaid に委ねる。
 * - 到着順の逆転や遅延があっても、解約済みの契約などが以前の状態に戻らないようにする。
 */
final class MembershipWebhookHandler
{
    /** @var list<string> */
    public const HANDLED = [
        'invoice.paid',
        'invoice.payment_failed',
        'invoice.payment_action_required',
        'customer.subscription.created',
        'customer.subscription.updated',
        'customer.subscription.deleted',
    ];

    public function __construct(
        private readonly MembershipSubscriptionService $subscriptions,
        private readonly MembershipBillingService $billing,
    ) {}

    public function handles(string $type): bool
    {
        return in_array($type, self::HANDLED, true);
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array{result: 'processed'|'ignored', membership_id: ?int, note: ?string}
     */
    public function handle(string $type, array $event): array
    {
        $object = $event['data']['object'] ?? null;

        if (! is_array($object)) {
            return ['result' => 'ignored', 'membership_id' => null, 'note' => __('messages.webhook.object_unidentified')];
        }

        $subscriptionId = $this->subscriptionIdFrom($type, $object);

        if ($subscriptionId === null) {
            return ['result' => 'ignored', 'membership_id' => null, 'note' => __('messages.webhook.subscription_unidentified')];
        }

        $membership = Membership::query()->where('stripe_subscription_id', $subscriptionId)->first();

        if ($membership === null) {
            // 契約作成時のタイムアウトなどで Stripe の契約 ID を保存できなかった場合は、
            // metadata.membership_id から申込中の契約を特定し、再び対応付ける。
            $membership = $this->adoptFromMetadata($type, $object, $subscriptionId);
        }

        if ($membership === null) {
            return ['result' => 'ignored', 'membership_id' => null, 'note' => __('messages.webhook.membership_not_found')];
        }

        match ($type) {
            'invoice.paid' => $this->billing->recordInvoicePaid($membership, $object),
            'invoice.payment_failed', 'invoice.payment_action_required' => $this->billing->handlePaymentIssue($membership, $object),
            default => $this->subscriptions->syncFromStripe($membership),
        };

        return ['result' => 'processed', 'membership_id' => (int) $membership->id, 'note' => null];
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function subscriptionIdFrom(string $type, array $object): ?string
    {
        if (str_starts_with($type, 'invoice.')) {
            // Stripe API 2026-08-26.dahlia で invoice.subscription は
            // parent.subscription_details.subscription へ移動。旧形にもフォールバック。
            $nested = $object['parent']['subscription_details']['subscription'] ?? null;

            if (is_array($nested)) {
                $nested = $nested['id'] ?? null;
            }

            $candidate = $object['subscription'] ?? $nested;
        } else {
            $candidate = $object['id'] ?? null;
        }

        return is_string($candidate) && $candidate !== '' ? $candidate : null;
    }

    /**
     * customer.subscription.* の metadata.membership_id で申込中の契約を特定し、
     * stripe_subscription_id が未登録の場合だけイベントの契約 ID を採用して同期する。
     *
     * @param  array<string, mixed>  $object
     */
    private function adoptFromMetadata(string $type, array $object, string $subscriptionId): ?Membership
    {
        if (str_starts_with($type, 'invoice.')) {
            return null; // invoice の metadata は subscription の metadata と別物。採用しない。
        }

        $membershipId = $object['metadata']['membership_id'] ?? null;

        if (! is_string($membershipId) && ! is_int($membershipId)) {
            return null;
        }

        return DB::transaction(function () use ($membershipId, $subscriptionId): ?Membership {
            $membership = Membership::query()->whereKey($membershipId)->lockForUpdate()->first();

            if ($membership === null) {
                return null;
            }

            if ($membership->stripe_subscription_id === null
                && ! Membership::query()->where('stripe_subscription_id', $subscriptionId)->exists()) {
                $membership->forceFill(['stripe_subscription_id' => $subscriptionId])->save();
            }

            // 別の subscription をすでに持つ membership には対応イベントではない。
            return $membership->stripe_subscription_id === $subscriptionId ? $membership : null;
        });
    }
}
