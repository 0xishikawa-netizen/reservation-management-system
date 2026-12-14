<?php

declare(strict_types=1);

namespace App\Actions\Customer;

use App\Domain\Reservation\GuestReservationTokenService;
use App\Enums\Membership\MembershipStatus;
use App\Enums\Reservation\ReservationStatus;
use App\Models\Customer;
use App\Models\Membership;
use App\Models\Reservation;
use App\Models\TrustedDevice;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * 削除の依頼や保持期間の終了に対応して、顧客を識別できる情報を消す。
 *
 * 予約・来店・決済の記録は帳簿として残すため、行は削除せず個人情報だけを置き換える。
 * 元に戻せない操作。
 */
final class AnonymizeCustomer
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly GuestReservationTokenService $guestTokens,
    ) {}

    public function execute(Customer $customer): void
    {
        DB::transaction(function () use ($customer): void {
            $user = User::query()->whereKey($customer->user_id)->lockForUpdate()->firstOrFail();
            $customer = Customer::query()->whereKey($customer->user_id)->lockForUpdate()->firstOrFail();

            $this->assertCanAnonymize($user, $customer);

            $originalEmail = $user->email;

            $user->forceFill([
                'name' => '削除済みの顧客',
                'email' => 'deleted-'.Str::uuid().'@app.invalid',
                'email_verified_at' => null,
                'password' => null,
                'remember_token' => null,
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'is_active' => false,
            ])->save();

            // phone_hmac はモデルの保存時に phone と一緒に消える。
            $customer->forceFill([
                'kana' => '',
                'phone' => null,
                'phone_hmac' => null,
                'birthday' => null,
                'gender' => null,
                'note' => null,
                'acquisition_note' => null,
                'visit_purpose_note' => null,
                'referrer_name' => null,
                'referrer_customer_id' => null,
                'anonymized_at' => now(),
                'prefecture' => null,
                'city' => null,
            ])->save();

            // 発行済みの予約確認リンクと信頼済み端末から、匿名化後に入り直せないようにする。
            // 予約のメモと取消理由は自由記述なので、個人情報が含まれ得る。記録は残して中身だけ消す。
            Reservation::query()
                ->where('customer_id', $user->getKey())
                ->update(['notes' => null, 'cancel_reason' => null]);

            $this->guestTokens->revokeForCustomer((int) $user->getKey());
            TrustedDevice::query()->where('user_id', $user->getKey())->delete();
            $user->socialAccounts()->delete();
            DB::table('sessions')->where('user_id', $user->getKey())->delete();
            DB::table('password_reset_tokens')->where('email', $originalEmail)->delete();
            DB::table('mfa_sms_challenges')->where('user_id', $user->getKey())->delete();

            $this->auditLogger->log('customer.anonymized', $customer, "顧客を匿名化 #{$user->getKey()}", null);
        });
    }

    private function assertCanAnonymize(User $user, Customer $customer): void
    {
        if ($user->staff()->exists() || $user->hasAnyRole(['admin', 'manager', 'staff'])) {
            throw new RuntimeException('スタッフを兼ねるアカウントは匿名化できません。');
        }

        $hasUpcomingReservation = Reservation::query()
            ->where('customer_id', $customer->user_id)
            ->where('ends_at', '>=', now())
            ->whereNotIn('status', [ReservationStatus::Canceled, ReservationStatus::Expired])
            ->exists();

        if ($hasUpcomingReservation) {
            throw new RuntimeException('今後の予約があるため匿名化できません。先に取り消してください。');
        }

        $hasLiveMembership = Membership::query()
            ->where('customer_id', $customer->user_id)
            ->where('status', '!=', MembershipStatus::Canceled)
            ->exists();

        if ($hasLiveMembership) {
            throw new RuntimeException('継続中の月額会員のため匿名化できません。先に解約してください。');
        }
    }
}
