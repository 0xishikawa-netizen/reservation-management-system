<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Payment\PaymentService;
use App\Enums\Payment\RefundStatus;
use App\Exceptions\Payment\PaymentGatewayException;
use App\Models\PaymentRefund;
use Illuminate\Console\Command;

/**
 * タイムアウトなどで Stripe の応答を確認できず、保留中のまま残った返金を再試行する。
 * 二重返金を防ぐため、保存済みの refund_operation_id から同じ冪等キーを生成して再送する。
 *
 * - 再試行は PaymentService::retryRefund に集約する。
 * - 進行中の refund() と競合しないよう、指定した猶予時間を過ぎた返金だけを対象にする。
 * - retryRefund ではトランザクションの外で Stripe と通信する。
 * - 拒否や結果不明の記録で pending 以外に変わった返金は次回の対象から外れる。
 */
final class SettlePendingRefunds extends Command
{
    private const GRACE_MINUTES = 5;

    private const BATCH = 100;

    /** @var string */
    protected $signature = 'payments:settle-pending-refunds {--dry-run}';

    /** @var string */
    protected $description = 'timeout 等で pending のまま止まった返金を冪等キーで再送し settle する';

    public function handle(PaymentService $payments): int
    {
        $cutoff = now()->subMinutes(self::GRACE_MINUTES);

        $stuck = PaymentRefund::query()
            ->where('status', RefundStatus::Pending->value)
            ->where('updated_at', '<', $cutoff)
            ->orderBy('id')
            ->limit(self::BATCH)
            ->get();

        if ((bool) $this->option('dry-run')) {
            $this->info(sprintf('再送対象の pending 返金: %d 件（dry-run）', $stuck->count()));

            return self::SUCCESS;
        }

        $settled = 0;
        $unresolved = 0;

        foreach ($stuck as $refund) {
            try {
                $result = $payments->retryRefund($refund);

                if ($result->status === RefundStatus::Succeeded) {
                    $settled++;
                } else {
                    $unresolved++;
                }
            } catch (PaymentGatewayException) {
                // 拒否や結果不明の記録は retryRefund が行うため、ここでは件数だけを集計する。
                $unresolved++;
            }
        }

        $this->info(sprintf('settle: %d 件 / 未解決: %d 件', $settled, $unresolved));

        return self::SUCCESS;
    }
}
