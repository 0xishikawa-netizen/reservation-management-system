<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Actions\Customer\CreateProvisionalCustomer;
use App\Domain\Membership\Gateway\Dto\SubscriptionResult;
use App\Domain\Membership\Gateway\FakeMembershipStripeGateway;
use App\Domain\Membership\MembershipLedgerService;
use App\Domain\Membership\MembershipReservationService;
use App\Domain\Membership\MembershipSubscriptionService;
use App\Domain\Payment\Gateway\Dto\PaymentIntentResult;
use App\Domain\Payment\Gateway\Dto\RefundResult;
use App\Domain\Payment\Gateway\FakeStripeGateway;
use App\Domain\Payment\Gateway\StripeGateway;
use App\Domain\Payment\PaymentService;
use App\Domain\Payment\ReservationCheckoutSaga;
use App\Domain\Payment\Webhook\StripeWebhookProcessor;
use App\Domain\Reservation\ReservationService;
use App\Enums\Membership\MembershipStatus;
use App\Enums\Payment\PaymentStatus;
use App\Exceptions\Membership\InsufficientMembershipBalanceException;
use App\Exceptions\Payment\PaymentGatewayException;
use App\Exceptions\Reservation\StaleReservationException;
use App\Models\Customer;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\Reservation;
use App\Models\User;
use App\Models\WebhookEvent;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * 公開前のセキュリティレビューで直した、決済・月額会員・予約まわりの回帰テスト。
 */
final class SecurityReviewRegressionTest extends TestCase
{
    // 決済処理は transaction の外で Stripe を呼ぶため、RefreshDatabase は使わない。
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-09-15 09:00:00');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-15 09:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_pending_membership_cannot_be_resumed_with_another_plan(): void
    {
        $customer = Customer::factory()->create();
        $saved = MembershipPlan::factory()->create();
        $other = MembershipPlan::factory()->create();
        Membership::factory()->pending()->create([
            'customer_id' => $customer->user_id,
            'membership_plan_id' => $saved->id,
        ]);

        try {
            app(MembershipSubscriptionService::class)->startSubscription($customer, $other);
            $this->fail('別のプランで未完了の申込を再開できました。');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('membership_plan_id', $exception->errors());
        }

        $this->assertDatabaseCount('memberships', 1);
    }

    public function test_resending_a_refund_operation_creates_only_one_refund(): void
    {
        $actor = User::factory()->create();
        $payment = $this->succeededPayment(1000);
        $this->stripe()->queue(FakeStripeGateway::REFUND, new RefundResult(
            id: 're_once',
            status: 'succeeded',
            amount: 300,
            currency: 'jpy',
            paymentIntentId: $payment->stripe_payment_intent_id,
        ));
        $operationId = '99999999-2222-4333-8444-555555555555';
        $service = app(PaymentService::class);

        $first = $service->refund($payment, 300, '顧客都合', $actor, $operationId);
        $second = $service->refund($payment->refresh(), 300, '顧客都合', $actor, $operationId);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, PaymentRefund::query()->count());
        $this->assertCount(1, $this->stripe()->callsFor(FakeStripeGateway::REFUND));
        $this->assertSame(300, (int) $payment->refresh()->refunded_amount);
    }

    public function test_a_refund_operation_id_cannot_be_reused_for_another_amount(): void
    {
        $actor = User::factory()->create();
        $payment = $this->succeededPayment(1000);
        $operationId = '99999999-2222-4333-8444-666666666666';
        $service = app(PaymentService::class);
        $service->refund($payment, 300, '顧客都合', $actor, $operationId);

        $this->expectException(ValidationException::class);
        $service->refund($payment->refresh(), 400, '顧客都合', $actor, $operationId);
    }

    public function test_capture_is_not_attempted_when_the_authorized_amount_differs(): void
    {
        $payment = Payment::factory()->create([
            'status' => PaymentStatus::Authorized,
            'amount' => 1000,
            'stripe_payment_intent_id' => 'pi_capturable_short',
            'authorized_at' => now(),
        ]);
        $this->stripe()->setPaymentIntent(new PaymentIntentResult(
            id: 'pi_capturable_short',
            status: 'requires_capture',
            amount: 1000,
            amountCapturable: 999,
            amountReceived: 0,
            currency: (string) $payment->currency,
        ));

        try {
            app(ReservationCheckoutSaga::class)->syncAndAdvance($payment);
            $this->fail('与信額が足りないまま取得へ進みました。');
        } catch (PaymentGatewayException) {
            // 整合性の確認で止まる。
        }

        $this->assertCount(0, $this->stripe()->callsFor(FakeStripeGateway::CAPTURE));
    }

    public function test_capture_with_a_short_received_amount_is_not_marked_as_paid(): void
    {
        $payment = Payment::factory()->create([
            'status' => PaymentStatus::Authorized,
            'amount' => 1000,
            'stripe_payment_intent_id' => 'pi_short',
            'authorized_at' => now(),
        ]);
        $this->stripe()->setPaymentIntent($this->intent($payment, 'requires_capture', 0));
        $this->stripe()->queue(FakeStripeGateway::CAPTURE, $this->intent($payment, 'succeeded', 999));

        try {
            app(PaymentService::class)->capture($payment);
            $this->fail('金額が足りない取得を受け付けました。');
        } catch (PaymentGatewayException) {
            // 整合性の確認で止まる。
        }

        $payment->refresh();
        $this->assertNotSame(PaymentStatus::Succeeded, $payment->status);
        $this->assertTrue((bool) $payment->needs_attention);
    }

    public function test_webhook_being_processed_is_not_processed_twice(): void
    {
        $this->receivedEvent('evt_busy');

        $result = app(StripeWebhookProcessor::class)->process($this->updatedEvent('evt_busy'));

        $this->assertSame('failed', $result);
        $this->assertSame(
            MembershipStatus::Active,
            Membership::query()->where('stripe_subscription_id', 'sub_busy')->firstOrFail()->status,
        );
    }

    public function test_abandoned_webhook_processing_is_taken_over_after_a_while(): void
    {
        $this->receivedEvent('evt_stale');
        Carbon::setTestNow(now()->addMinutes(6));
        CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinutes(6));

        $result = app(StripeWebhookProcessor::class)->process($this->updatedEvent('evt_stale'));

        $this->assertSame('processed', $result);
    }

    public function test_replayed_invoice_does_not_revert_a_refunded_payment(): void
    {
        $customer = Customer::factory()->create();
        $plan = MembershipPlan::factory()->create(['usage_count_per_period' => 4]);
        Membership::factory()->create([
            'customer_id' => $customer->user_id,
            'membership_plan_id' => $plan->id,
            'stripe_subscription_id' => 'sub_refunded',
            'status' => MembershipStatus::Active->value,
            'current_period_start' => '2026-09-01',
            'current_period_end' => '2026-10-01',
        ]);
        app(FakeMembershipStripeGateway::class)->setSubscription('sub_refunded', new SubscriptionResult(
            stripeSubscriptionId: 'sub_refunded',
            stripeStatus: 'active',
            cancelAtPeriodEnd: false,
            currentPeriodStart: '2026-09-01',
            currentPeriodEnd: '2026-10-01',
            latestInvoiceStatus: 'paid',
        ));
        $processor = app(StripeWebhookProcessor::class);
        $paid = [
            'type' => 'invoice.paid',
            'data' => ['object' => [
                'id' => 'in_refunded', 'object' => 'invoice', 'subscription' => 'sub_refunded',
                'amount_paid' => 24000, 'amount_due' => 24000,
            ]],
        ];
        $processor->process(['id' => 'evt_paid_1'] + $paid);
        $payment = Payment::query()->where('payment_operation_id', 'inv:in_refunded')->firstOrFail();
        $payment->forceFill(['status' => PaymentStatus::Refunded, 'refunded_amount' => 24000])->save();

        $processor->process(['id' => 'evt_paid_2'] + $paid);

        $this->assertSame(PaymentStatus::Refunded, $payment->refresh()->status);
    }

    public function test_canceling_membership_cannot_be_rescheduled_past_the_period_end(): void
    {
        $customer = Customer::factory()->create();
        $plan = MembershipPlan::factory()->create(['usage_count_per_period' => 4]);
        $membership = Membership::factory()->create([
            'customer_id' => $customer->user_id,
            'membership_plan_id' => $plan->id,
            'status' => MembershipStatus::Canceling->value,
            'cancel_at_period_end' => true,
            'current_period_start' => '2026-09-01',
            'current_period_end' => '2026-10-01',
        ]);
        app(MembershipLedgerService::class)->grant($membership, '2026-09-01', 4);
        $reservation = Reservation::factory()->create([
            'customer_id' => $customer->user_id,
            'starts_at' => '2026-09-20 10:00:00',
            'ends_at' => '2026-09-20 11:00:00',
        ]);
        $memberships = app(MembershipReservationService::class);
        $memberships->reserve($reservation);

        $this->expectException(InsufficientMembershipBalanceException::class);
        $memberships->assertUsableOn($reservation, CarbonImmutable::parse('2026-10-05 10:00:00'));
    }

    public function test_cancel_from_a_stale_screen_is_rejected(): void
    {
        $reservation = Reservation::factory()->create([
            'starts_at' => '2026-09-20 10:00:00',
            'ends_at' => '2026-09-20 11:00:00',
        ]);

        $this->expectException(StaleReservationException::class);
        app(ReservationService::class)->cancel(
            $reservation,
            'テスト',
            null,
            expectedVersion: (int) $reservation->refresh()->version + 1,
        );
    }

    public function test_discarding_a_provisional_customer_leaves_no_personal_data(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $action = app(CreateProvisionalCustomer::class);
        $customer = $action->executeGuest(['name' => '架空 花子', 'phone' => '090-0000-0000']);
        $userId = (int) $customer->user_id;

        $action->discard($customer);

        $this->assertDatabaseMissing('customers', ['user_id' => $userId]);
        $this->assertDatabaseMissing('users', ['id' => $userId]);
        $this->assertDatabaseMissing('model_has_roles', ['model_id' => $userId]);
    }

    private function stripe(): FakeStripeGateway
    {
        $gateway = app(StripeGateway::class);
        $this->assertInstanceOf(FakeStripeGateway::class, $gateway);

        return $gateway;
    }

    private function intent(Payment $payment, string $status, int $received): PaymentIntentResult
    {
        return new PaymentIntentResult(
            id: (string) $payment->stripe_payment_intent_id,
            status: $status,
            amount: (int) $payment->amount,
            amountCapturable: $status === 'requires_capture' ? (int) $payment->amount : 0,
            amountReceived: $received,
            currency: (string) $payment->currency,
            chargeId: $status === 'succeeded' ? 'ch_fake' : null,
        );
    }

    private function succeededPayment(int $amount): Payment
    {
        $payment = Payment::factory()->create([
            'status' => PaymentStatus::Succeeded,
            'amount' => $amount,
            'stripe_payment_intent_id' => 'pi_refund_once',
            'authorized_at' => now(),
            'paid_at' => now(),
        ]);
        $this->stripe()->setPaymentIntent($this->intent($payment, 'succeeded', $amount));

        return $payment;
    }

    /** 別の処理が受け付けた直後の状態を作る。 */
    private function receivedEvent(string $eventId): void
    {
        Membership::factory()->create([
            'customer_id' => Customer::factory()->create()->user_id,
            'stripe_subscription_id' => 'sub_busy',
            'status' => MembershipStatus::Active->value,
        ]);
        app(FakeMembershipStripeGateway::class)->setSubscription('sub_busy', new SubscriptionResult(
            stripeSubscriptionId: 'sub_busy',
            stripeStatus: 'active',
            cancelAtPeriodEnd: true,
            currentPeriodStart: '2026-09-01',
            currentPeriodEnd: '2026-10-01',
        ));
        (new WebhookEvent)->forceFill([
            'stripe_event_id' => $eventId,
            'type' => 'customer.subscription.updated',
            'status' => 'received',
            'attempts' => 1,
            'received_at' => now(),
        ])->save();
    }

    /** @return array<string, mixed> */
    private function updatedEvent(string $eventId): array
    {
        return [
            'id' => $eventId,
            'type' => 'customer.subscription.updated',
            'data' => ['object' => ['id' => 'sub_busy', 'object' => 'subscription']],
        ];
    }
}
