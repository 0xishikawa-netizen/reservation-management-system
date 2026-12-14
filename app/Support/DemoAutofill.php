<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * 認証画面に自動入力する開発用アカウントを返す。
 *
 * 画面へパスワードを渡すため、local 以外では必ず空にする。
 * 実在し、設定のパスワードと一致するアカウントだけを返す。
 */
final class DemoAutofill
{
    /** @return list<array{label: string, email: string, password: string}> */
    public static function accounts(): array
    {
        if (! self::enabled()) {
            return [];
        }

        $candidates = [
            ['label' => '管理者', 'email' => (string) config('dev_admin.email'), 'password' => (string) config('dev_admin.password')],
            ['label' => '顧客', 'email' => (string) config('demo.customer.email'), 'password' => (string) config('demo.customer.password')],
        ];

        return array_values(array_filter($candidates, static function (array $account): bool {
            $user = User::query()->where('email', $account['email'])->first();

            return $user !== null && Hash::check($account['password'], (string) $user->password);
        }));
    }

    /** ログイン中の利用者が開発用アカウントのときだけ、そのパスワードを返す。 */
    public static function passwordFor(?User $user): ?string
    {
        foreach (self::accounts() as $account) {
            if ($user !== null && $account['email'] === $user->email) {
                return $account['password'];
            }
        }

        return null;
    }

    public static function enabled(): bool
    {
        return app()->environment('local') && (bool) config('demo.autofill');
    }
}
