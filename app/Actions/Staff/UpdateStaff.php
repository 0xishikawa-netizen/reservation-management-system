<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Models\Staff;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class UpdateStaff
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /** @param  array<string, mixed>  $data */
    public function execute(
        Staff $staff,
        array $data,
        ?Authenticatable $actor = null,
    ): Staff {
        return DB::transaction(function () use ($staff, $data, $actor): Staff {
            $user = $staff->user()->firstOrFail();
            $oldRole = $user->getRoleNames()->first();
            $newRole = $data['role'] ?? null;
            $changesRole = is_string($newRole) && $newRole !== $oldRole;

            $this->assertMayManage($user, $changesRole, $actor);

            // 降格とログイン無効化を直列化し、同時操作でも有効な管理者が残るようにする。
            Role::query()
                ->where('name', 'admin')
                ->where('guard_name', 'web')
                ->lockForUpdate()
                ->firstOrFail();

            if (array_key_exists('is_active', $data)) {
                $this->applyLoginAccess($staff, $user, (bool) $data['is_active'], $actor);
            }

            $attributes = [
                'display_name' => $data['display_name'],
            ];

            if (array_key_exists('color', $data)) {
                $attributes['color'] = $data['color'] ?? '#888888';
            }

            if (array_key_exists('is_bookable', $data)) {
                $attributes['is_bookable'] = $data['is_bookable'];
            }

            if (array_key_exists('sort_order', $data)) {
                $attributes['sort_order'] = $data['sort_order'] ?? 0;
            }

            $staff->update($attributes);

            if ($changesRole) {
                $user->syncRoles([$newRole]);

                if ($oldRole === 'admin' && User::role('admin')->where('is_active', true)->lockForUpdate()->first(['id']) === null) {
                    throw ValidationException::withMessages([
                        'role' => __('messages.staff.cannot_demote_last_admin'),
                    ]);
                }

                $this->auditLogger->log(
                    'staff.role_changed',
                    $staff,
                    sprintf(
                        'スタッフ「%s」のロールを %s → %s に変更',
                        $staff->display_name,
                        $oldRole ?? '未設定',
                        $newRole,
                    ),
                    $actor,
                );
            }

            $this->auditLogger->log(
                'staff.updated',
                $staff,
                "スタッフ「{$staff->display_name}」を更新",
                $actor,
            );

            return $staff->refresh();
        });
    }

    /**
     * ロールの変更と管理者アカウントの編集は、管理者だけに許す。
     * staff.manage を委譲された利用者が、自分や他人を管理者に昇格できないようにする。
     */
    private function assertMayManage(User $target, bool $changesRole, ?Authenticatable $actor): void
    {
        // actor が無いのはコンソールなどの内部処理。画面からの操作は必ず actor を渡す。
        if ($actor === null || ($actor instanceof User && $actor->hasRole('admin'))) {
            return;
        }

        if ($changesRole) {
            throw ValidationException::withMessages(['role' => __('messages.staff.role_requires_admin')]);
        }

        if ($target->hasRole('admin')) {
            throw ValidationException::withMessages(['display_name' => __('messages.staff.admin_requires_admin')]);
        }
    }

    /**
     * ログイン可否（is_active）を切り替える。
     * - 自分自身を無効化することはできない（即ロックアウトを防ぐ）。
     * - 有効な admin が居なくなる変更はできない（最後の管理者ロックアウト対策）。
     */
    private function applyLoginAccess(Staff $staff, User $user, bool $isActive, ?Authenticatable $actor): void
    {
        if ($isActive === $user->is_active) {
            return;
        }

        if (! $isActive) {
            if ($actor !== null && (int) $actor->getAuthIdentifier() === (int) $user->getKey()) {
                throw ValidationException::withMessages([
                    'is_active' => __('messages.staff.cannot_disable_self'),
                ]);
            }

            if ($user->hasRole('admin')) {
                // ロック読み取りにして、待っている間に確定した無効化も反映する。
                $remainingActiveAdmins = User::role('admin')
                    ->where('is_active', true)
                    ->where('id', '!=', $user->getKey())
                    ->lockForUpdate()
                    ->first(['id']) !== null;

                if (! $remainingActiveAdmins) {
                    throw ValidationException::withMessages([
                        'is_active' => __('messages.staff.cannot_disable_last_admin'),
                    ]);
                }
            }
        }

        $user->update(['is_active' => $isActive]);

        $this->auditLogger->log(
            'staff.login_access_changed',
            $staff,
            sprintf(
                'スタッフ「%s」のログインを%sにしました',
                $staff->display_name,
                $isActive ? '許可' : '無効化',
            ),
            $actor,
        );
    }
}
