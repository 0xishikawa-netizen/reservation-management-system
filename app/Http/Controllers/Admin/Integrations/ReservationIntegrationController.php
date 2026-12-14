<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Integrations;

use App\Domain\Integration\Enum\OutboxStatus;
use App\Domain\Integration\Service\OutboxDispatcher;
use App\Http\Controllers\Controller;
use App\Models\ReservationSyncOutbox;
use App\Queries\ReservationIntegrationStatusQuery;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 店舗スタッフ向けに外部予約の同期状態を表示する。
 * 管理画面では要確認の競合を表示し、送信の手動再試行だけを受け付ける。競合の解決は行わない。
 */
class ReservationIntegrationController extends Controller
{
    public function show(ReservationIntegrationStatusQuery $query): Response
    {
        return Inertia::render('Admin/Integrations/Reservations', $query->get());
    }

    /**
     * failed または needs_attention の送信を再試行する。再認証を求め、操作を監査ログに残す。
     */
    public function retryOutbox(
        Request $request,
        ReservationSyncOutbox $reservationSyncOutbox,
        OutboxDispatcher $dispatcher,
        AuditLogger $auditLogger,
    ): RedirectResponse {
        abort_unless(
            in_array($reservationSyncOutbox->status, [OutboxStatus::Failed, OutboxStatus::NeedsAttention], true),
            422,
        );

        $reservationSyncOutbox->forceFill([
            'status' => OutboxStatus::Pending,
            'available_at' => now(),
            'locked_at' => null,
            'locked_by' => null,
        ])->save();

        $auditLogger->log(
            'integration.outbox.retried',
            $reservationSyncOutbox,
            "外部連携 Outbox #{$reservationSyncOutbox->id}（{$reservationSyncOutbox->provider} / {$reservationSyncOutbox->operation->value}）を再投入",
            $request->user(),
        );

        // ほかの行を処理中にしないよう、指定した 1 行だけを確保して直ちに再試行する。
        $claimed = $dispatcher->claimById(
            (int) $reservationSyncOutbox->id,
            'admin:'.($request->user()?->getAuthIdentifier() ?? '0'),
        );
        if ($claimed !== null) {
            $dispatcher->process($claimed);
        }

        return back()->with('success', __('messages.integration.outbox_requeued'));
    }
}
