<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Auth\MfaPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * staff、manager、admin が TOTP を設定していない場合は設定画面へ誘導する。
 *
 * 認証手段の変更に判定が追従できるよう、各カラムを直接参照せず {@see MfaPolicy} を使う。
 */
class EnsureStaffMfa
{
    /** @var list<string> */
    private const EXCLUDED_ROUTES = [
        'admin.mfa.show',
        'admin.mfa.phone.start',
        'admin.mfa.phone.verify',
        // TOTP セットアップ導線（setup 中に自分自身をブロックしない）
        'admin.two-factor-setup',
        'two-factor.enable',
        'two-factor.confirm',
        'two-factor.disable',
        'two-factor.qr-code',
        'two-factor.secret-key',
        'two-factor.recovery-codes',
        'two-factor.regenerate-recovery-codes',
        'password.confirm',
        'password.confirm.store',
        'logout',
    ];

    public function __construct(private readonly MfaPolicy $mfaPolicy) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs(...self::EXCLUDED_ROUTES)) {
            return $next($request);
        }

        if ($this->mfaPolicy->needsSetup($request->user())) {
            return redirect()->route('admin.mfa.show');
        }

        return $next($request);
    }
}
