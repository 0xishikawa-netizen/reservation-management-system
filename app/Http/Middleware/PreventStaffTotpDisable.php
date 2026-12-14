<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Auth\MfaPolicy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * 業務ロール（staff / manager / admin）による TOTP 無効化を止める（自己ロックアウト対策）。
 *
 * 多要素認証の要件を満たすのは TOTP だけなので、業務ロールのユーザーが
 * Fortify の two-factor.disable を実行すると管理画面に入るたびに設定画面へ戻される。
 * 端末変更時は新しい QR コードで認証アプリに再登録する。
 *
 * Fortify がルートを登録するため、ルート定義ではなく web グループの
 * middleware で横断的に防ぐ。
 */
class PreventStaffTotpDisable
{
    public function __construct(private readonly MfaPolicy $mfaPolicy) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->routeIs('two-factor.disable')) {
            return $next($request);
        }

        $user = $request->user();

        if ($user !== null && $this->mfaPolicy->isRequiredFor($user)) {
            throw ValidationException::withMessages([
                'two_factor' => __('messages.auth.staff_totp_required')
                    .__('messages.auth.staff_totp_reset_hint'),
            ]);
        }

        return $next($request);
    }
}
