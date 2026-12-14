<?php

declare(strict_types=1);

namespace App\Domain\Integration\Provider;

use App\Domain\Integration\Dto\ExternalReservationData;
use App\Domain\Integration\Exception\ProviderAmbiguousException;
use App\Domain\Integration\Exception\ProviderPermanentException;
use App\Domain\Integration\Exception\ProviderTransientException;
use Throwable;

/**
 * 模擬サービスの応答をテストから指定するためのメモリ上のストア。
 *
 * テスト専用の分岐を業務ロジックに持ち込まず、取得結果や通信エラー、応答の欠落、
 * データの重複や到着順の逆転を再現する。コンテナ内で同じインスタンスを共有する。
 * 指定がなければ取得結果は 0 件とし、同じ作成要求には同じ仮の ID を返す。
 */
final class MockReservationStore
{
    /** @var array<string, ExternalReservationData> externalId => 現在値（reconcile 用） */
    private array $externalState = [];

    /** @var list<Throwable> 次の write 呼び出しで投げる例外（FIFO・1 回消費） */
    private array $failWriteQueue = [];

    /** @var list<Throwable> 次の fetch 呼び出しで投げる例外（FIFO・1 回消費） */
    private array $failFetchQueue = [];

    /** @var list<array{op: string, external_id: ?string, idempotency_key: string, reservation_id: int}> 実際に外部へ届いた write */
    private array $appliedWrites = [];

    /** @var array<string, string> idempotency_key => externalId（同一 key の create を 1 回に収束） */
    private array $idempotentCreates = [];

    private int $sequence = 0;

    private string $healthState = 'ok';

    // テスト用の応答設定

    /**
     * 定期取得と照合の両方で参照する外部予約を設定する。
     * 指定期間内の最新状態を返すため、pushInbound と setExternalState の動作は同じ。
     */
    public function pushInbound(ExternalReservationData $data): void
    {
        $this->externalState[$data->externalReservationId] = $data;
    }

    public function setExternalState(ExternalReservationData $data): void
    {
        $this->externalState[$data->externalReservationId] = $data;
    }

    public function removeExternalState(string $externalId): void
    {
        unset($this->externalState[$externalId]);
    }

    public function failNextWrite(Throwable $exception): void
    {
        $this->failWriteQueue[] = $exception;
    }

    public function failNextFetch(Throwable $exception): void
    {
        $this->failFetchQueue[] = $exception;
    }

    public function transientNextWrite(string $message = 'mock transient'): void
    {
        $this->failNextWrite(new ProviderTransientException($message));
    }

    public function permanentNextWrite(string $message = 'mock permanent'): void
    {
        $this->failNextWrite(new ProviderPermanentException($message));
    }

    /** 作成または更新に成功した後、応答だけが失われた状況を再現する。 */
    public function ambiguousNextWrite(string $message = 'mock response lost'): void
    {
        $this->failWriteQueue[] = new ProviderAmbiguousException($message);
    }

    public function setHealth(string $state): void
    {
        $this->healthState = $state;
    }

    // 模擬サービスから呼び出す処理

    public function health(): string
    {
        return $this->healthState;
    }

    /**
     * 定期取得と照合で、指定期間内の最新状態を返す。failNextFetch を使うと次の 1 回だけ失敗する。
     *
     * @return list<ExternalReservationData>
     */
    public function fetchCurrent(): array
    {
        $failure = array_shift($this->failFetchQueue);

        if ($failure !== null) {
            throw $failure;
        }

        return array_values($this->externalState);
    }

    public function applyCreate(string $idempotencyKey, int $reservationId): string
    {
        $failure = array_shift($this->failWriteQueue);

        if ($failure !== null && ! $failure instanceof ProviderAmbiguousException) {
            throw $failure;
        }

        if (isset($this->idempotentCreates[$idempotencyKey])) {
            $externalId = $this->idempotentCreates[$idempotencyKey];
        } else {
            $this->sequence++;
            $externalId = 'mock-ext-'.$this->sequence;
            $this->idempotentCreates[$idempotencyKey] = $externalId;
            $this->appliedWrites[] = [
                'op' => 'create', 'external_id' => $externalId,
                'idempotency_key' => $idempotencyKey, 'reservation_id' => $reservationId,
            ];
        }

        if ($failure instanceof ProviderAmbiguousException) {
            // 処理は成功し、応答だけが失われた。同じ冪等キーで再試行すると同じ外部予約 ID を返す。
            throw $failure;
        }

        return $externalId;
    }

    public function applyUpdate(string $externalId, string $idempotencyKey, int $reservationId): void
    {
        $this->recordWrite('update', $externalId, $idempotencyKey, $reservationId);
    }

    public function applyCancel(string $externalId, string $idempotencyKey, int $reservationId): void
    {
        $this->recordWrite('cancel', $externalId, $idempotencyKey, $reservationId);
    }

    private function recordWrite(string $op, string $externalId, string $idempotencyKey, int $reservationId): void
    {
        $failure = array_shift($this->failWriteQueue);

        if ($failure !== null && ! $failure instanceof ProviderAmbiguousException) {
            throw $failure;
        }

        // 更新とキャンセルは繰り返しても結果が変わらない。同じキーの操作は 1 回と数える。
        $already = array_filter(
            $this->appliedWrites,
            static fn (array $w): bool => $w['op'] === $op && $w['idempotency_key'] === $idempotencyKey,
        );

        if ($already === []) {
            $this->appliedWrites[] = [
                'op' => $op, 'external_id' => $externalId,
                'idempotency_key' => $idempotencyKey, 'reservation_id' => $reservationId,
            ];
        }

        if ($failure instanceof ProviderAmbiguousException) {
            throw $failure;
        }
    }

    /**
     * @return list<array{op: string, external_id: ?string, idempotency_key: string, reservation_id: int}>
     */
    public function appliedWrites(): array
    {
        return $this->appliedWrites;
    }

    public function appliedWriteCount(?string $op = null): int
    {
        if ($op === null) {
            return count($this->appliedWrites);
        }

        return count(array_filter($this->appliedWrites, static fn (array $w): bool => $w['op'] === $op));
    }

    public function reset(): void
    {
        $this->externalState = [];
        $this->failWriteQueue = [];
        $this->failFetchQueue = [];
        $this->appliedWrites = [];
        $this->idempotentCreates = [];
        $this->sequence = 0;
        $this->healthState = 'ok';
    }
}
