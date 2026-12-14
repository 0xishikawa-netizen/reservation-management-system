<?php

declare(strict_types=1);

namespace App\Http\Controllers\Booking;

use App\Actions\Fortify\PasswordValidationRules;
use App\Domain\Reservation\GuestReservationTokenService;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class BookingMemberUpgradeController extends Controller
{
    use PasswordValidationRules;

    public function store(
        Request $request,
        string $selector,
        GuestReservationTokenService $guestTokens,
        AuditLogger $auditLogger,
    ): RedirectResponse {
        $tokenParts = explode('.', $selector, 2);

        if (count($tokenParts) !== 2) {
            abort(404);
        }

        $reservation = $guestTokens->resolve($tokenParts[0], $tokenParts[1]);

        if ($reservation === null) {
            abort(404);
        }

        $reservation->loadMissing('customer.user');
        $user = $reservation->customer->user;

        // 会員化済みのトークンから資格情報を再設定できないよう、一度だけ許可する。
        if ($this->isMember($user) || ! $this->canUpgrade($user)) {
            abort(404);
        }

        $usesPlaceholderEmail = Str::endsWith(Str::lower($user->email), '@app.invalid');

        if ($request->filled('email')) {
            $request->merge([
                'email' => Str::lower(trim((string) $request->input('email'))),
            ]);
        }

        $validated = $request->validate([
            'email' => [
                $usesPlaceholderEmail ? 'required' : 'nullable',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class, 'email')->ignore($user->id),
            ],
            'password' => $this->passwordRules(),
        ]);
        $email = isset($validated['email'])
            ? Str::lower(trim((string) $validated['email']))
            : $user->email;

        DB::transaction(function () use ($user, $email, $validated, $auditLogger, $guestTokens): void {
            // 同時に送信された場合に二重で設定しないよう、ロックしてから状態を確認し直す。
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            abort_if($this->isMember($locked) || ! $this->canUpgrade($locked), 404);

            $user->forceFill([
                'email' => $email,
                'email_verified_at' => null,
                'password' => Hash::make((string) $validated['password']),
            ])->save();
            // 会員はログインして予約を確認するため、ゲスト用のリンクは使えなくする。
            $guestTokens->revokeForCustomer((int) $user->getKey());

            $auditLogger->log(
                'customer.guest_upgraded_to_member',
                $user->customer,
                "ゲスト顧客を会員化 #{$user->id}",
                $user,
            );
        });

        Auth::login($user);
        $request->session()->regenerate();
        $user->sendEmailVerificationNotification();

        return redirect()
            ->route('home')
            ->with('success', __('messages.auth.member_upgrade_completed'));
    }

    /** 無効にしたアカウントと匿名化した顧客は、会員にできない。 */
    private function canUpgrade(User $user): bool
    {
        // is_active は DB 既定値を持つため、未読込の null は有効として扱う。
        return $user->is_active !== false
            && Customer::query()->whereKey($user->getKey())->whereNull('anonymized_at')->exists();
    }

    /** パスワードを持つか外部認証と連携済みなら、本人確認の済んだ会員とみなす。 */
    private function isMember(User $user): bool
    {
        return $user->password !== null || $user->socialAccounts()->exists();
    }
}
