<?php

declare(strict_types=1);

namespace App\Domain\Auth;

use App\Models\User;

/**
 * スタッフの多要素認証（MFA）の要件を一か所で判定する。
 *
 * ミドルウェア、画面、テストで同じ判定を使う。
 *
 * MFA の要件を満たすのは確認済みの 6 桁の TOTP のみ。
 * SMS は SIM スワップに弱いため、補助手段に限る。
 * メールアドレスとパスワード、または Google でログインした後、必要に応じて TOTP を求める。
 */
final class MfaPolicy
{
    /** MFA を必須とするロール。customer には課さない。 */
    public const REQUIRED_ROLES = ['staff', 'manager', 'admin'];

    /**
     * このユーザーに MFA が必要か。
     */
    public function isRequiredFor(?User $user): bool
    {
        return $user?->hasAnyRole(self::REQUIRED_ROLES) === true;
    }

    /**
     * MFA 要件を満たしているか（確認済み TOTP を持つ）。
     */
    public function isSatisfiedBy(User $user): bool
    {
        return $this->hasConfirmedTotp($user);
    }

    /**
     * setup 画面へ誘導すべきか。
     */
    public function needsSetup(?User $user): bool
    {
        return $user !== null
            && $this->isRequiredFor($user)
            && ! $this->isSatisfiedBy($user);
    }

    public function hasConfirmedTotp(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null;
    }

    /**
     * SMS OTP をフォールバックとして使えるか。
     *
     * **これだけでは `isSatisfiedBy()` を満たさない。**
     */
    public function hasVerifiedPhone(User $user): bool
    {
        return $user->staff?->phone_verified_at !== null;
    }

    /**
     * 主たる MFA 手段の数（現在は TOTP のみ、0 か 1）。
     */
    public function primaryMethodCount(User $user): int
    {
        return $this->hasConfirmedTotp($user) ? 1 : 0;
    }

    /**
     * TOTP を無効化すると MFA がゼロになる（＝業務ロールでは禁止）か。
     */
    public function wouldRemoveLastMethod(User $user): bool
    {
        return $this->isRequiredFor($user) && $this->primaryMethodCount($user) <= 1;
    }

    /**
     * 画面表示用の要約。**secret / recovery code / 電話番号平文を含めない。**
     *
     * @return array{
     *     required: bool,
     *     satisfied: bool,
     *     totp_confirmed: bool,
     *     phone_verified: bool
     * }
     */
    public function summaryFor(User $user): array
    {
        return [
            'required' => $this->isRequiredFor($user),
            'satisfied' => $this->isSatisfiedBy($user),
            'totp_confirmed' => $this->hasConfirmedTotp($user),
            'phone_verified' => $this->hasVerifiedPhone($user),
        ];
    }
}
