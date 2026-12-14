<?php

declare(strict_types=1);

namespace App\Domain\Membership;

use App\Models\Membership;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Stripe の月額契約を操作する際の冪等キー。
 * 保存済みの membership_operation_id を使い、再試行時に新しい ID を発行しない。
 *
 * - 契約の作成と即時解約には固定キーを使い、再送やジョブの再実行での重複を防ぐ。
 * - 解約予約と再開は繰り返し行えるため、操作ごとに保存した ID をキーに加える。
 */
final class MembershipIdempotencyKeyFactory
{
    public function subscriptionCreate(Membership $membership): string
    {
        return $this->for('subscription_create', $membership);
    }

    public function subscriptionCancel(Membership $membership): string
    {
        return $this->for('subscription_cancel', $membership, ['bucket' => $this->toggleOperationId($membership, 'cancel')]);
    }

    public function subscriptionResume(Membership $membership): string
    {
        return $this->for('subscription_resume', $membership, ['bucket' => $this->toggleOperationId($membership, 'resume')]);
    }

    public function subscriptionCancelNow(Membership $membership): string
    {
        return $this->for('subscription_cancel_now', $membership);
    }

    /**
     * 同じ操作の再試行では同じ値を返し、操作が完了した後は新しい値を発行する。
     * Stripe を呼ぶ前に保存するため、呼び出し側の transaction の外で使う。
     */
    private function toggleOperationId(Membership $membership, string $operation): string
    {
        return DB::transaction(function () use ($membership, $operation): string {
            $locked = Membership::query()->whereKey($membership->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->toggle_operation === $operation && $locked->toggle_operation_id !== null) {
                return (string) $locked->toggle_operation_id;
            }

            $id = (string) Str::uuid();
            $locked->forceFill(['toggle_operation' => $operation, 'toggle_operation_id' => $id])->save();

            return $id;
        });
    }

    /**
     * @param  array<string, string>  $extra  追加のプレースホルダ置換（{name} => value）
     */
    private function for(string $templateName, Membership $membership, array $extra = []): string
    {
        $operationId = Membership::query()
            ->whereKey($membership->getKey())
            ->value('membership_operation_id');

        if (! is_string($operationId) || $operationId === '') {
            throw new RuntimeException('永続化済みの membership_operation_id が必要です。');
        }

        $template = config("stripe.idempotency_key_templates.{$templateName}");

        if (! is_string($template) || ! str_contains($template, '{membership_operation_id}')) {
            throw new RuntimeException("Stripe Idempotency-Key テンプレート [{$templateName}] が不正です。");
        }

        $key = str_replace('{membership_operation_id}', $operationId, $template);

        foreach ($extra as $name => $value) {
            $key = str_replace('{'.$name.'}', $value, $key);
        }

        if (str_contains($key, '{') || str_contains($key, '}')) {
            throw new RuntimeException("Stripe Idempotency-Key テンプレート [{$templateName}] に未解決の値があります。");
        }

        return $key;
    }
}
