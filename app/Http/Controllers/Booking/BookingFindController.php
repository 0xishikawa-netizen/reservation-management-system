<?php

declare(strict_types=1);

namespace App\Http\Controllers\Booking;

use App\Domain\Auth\SmsOtpService;
use App\Domain\Reservation\GuestReservationTokenService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Booking\SendGuestLookupCodeRequest;
use App\Http\Requests\Booking\VerifyGuestLookupCodeRequest;
use App\Models\Customer;
use App\Models\Reservation;
use App\Support\Security\PiiHasher;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class BookingFindController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('Booking/Find', [
            'code_sent' => (bool) session('booking_find_code_sent', false),
        ]);
    }

    public function sendCode(
        SendGuestLookupCodeRequest $request,
        SmsOtpService $otp,
    ): RedirectResponse {
        $validated = $request->validated();

        // 顧客の有無を調べる前に常に同じ送信処理・応答を行い、存在を推測させない。
        $otp->sendForPhone(
            (string) $validated['phone'],
            SmsOtpService::PURPOSE_GUEST_LOOKUP,
            $request->ip(),
        );

        return redirect()
            ->route('booking.find.show')
            ->with('booking_find_code_sent', true)
            ->with('success', __('messages.otp.sent_enter_code'));
    }

    public function verify(
        VerifyGuestLookupCodeRequest $request,
        SmsOtpService $otp,
        GuestReservationTokenService $guestTokens,
    ): Response {
        $validated = $request->validated();
        $phone = (string) $validated['phone'];

        $otp->verifyForPhone(
            $phone,
            (string) $validated['code'],
            SmsOtpService::PURPOSE_GUEST_LOOKUP,
        );

        $phoneHmac = PiiHasher::phoneHmac($phone);
        $customerIds = $this->guestCustomerIds($phoneHmac, (string) $validated['name']);

        $reservations = Reservation::query()
            ->whereIn('customer_id', $customerIds)
            // 確認と取消が必要になる、これからの予約だけを返す。
            ->where('ends_at', '>=', now())
            ->with(['service:id,name'])
            ->orderByDesc('starts_at')
            ->get()
            ->map(function (Reservation $reservation) use ($guestTokens): array {
                $token = $guestTokens->issue($reservation);

                return [
                    'id' => (int) $reservation->id,
                    'date' => $reservation->starts_at->toDateString(),
                    'time' => $reservation->starts_at->format('H:i'),
                    'service_name' => $reservation->service->name,
                    'status' => $reservation->status->value,
                    'confirmation_url' => route('booking.confirmation.show', ['selector' => $token]),
                ];
            })
            ->values()
            ->all();

        return Inertia::render('Booking/FindResults', [
            'reservations' => $reservations,
        ]);
    }

    /**
     * SMS で電話番号を確認し、予約時の氏名も一致した未会員の顧客だけを返す。
     * 会員はログインして確認する。番号の共用や再割当てがあるため、電話番号だけでは本人とみなさない。
     *
     * @return list<int>
     */
    private function guestCustomerIds(?string $phoneHmac, string $name): array
    {
        if ($phoneHmac === null) {
            return [];
        }

        $normalize = static fn (string $value): string => (string) preg_replace('/\s+/u', '', $value);

        return Customer::query()
            ->where('phone_hmac', $phoneHmac)
            // 電話予約の仮登録は氏名が自動で付くことがあるため、Web 予約に限る。
            ->where('created_via', 'web')
            ->whereNull('anonymized_at')
            ->whereHas('user', fn ($query) => $query->whereNull('password')->whereDoesntHave('socialAccounts'))
            ->with('user:id,name')
            ->get()
            ->filter(fn (Customer $customer): bool => $normalize($customer->user->name) === $normalize($name))
            ->map(fn (Customer $customer): int => (int) $customer->user_id)
            ->values()
            ->all();
    }
}
