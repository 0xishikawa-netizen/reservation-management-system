<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 外部サービスへの送信待ちデータを保存する。
 * 予約を更新するトランザクション内で 1 行作成し、コミット後にキューを通じて送信する。
 * 同じ操作の再試行には同じ idempotency_key を使い、外部予約の二重作成を防ぐ。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservation_sync_outbox', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 32);
            $table->foreignId('reservation_id')->constrained('reservations')->cascadeOnDelete();
            $table->string('operation', 12);              // 操作の値: create / update / cancel
            $table->string('idempotency_key', 120)->unique();
            $table->json('payload_json')->nullable();     // 個人情報を含めず、送信に必要な項目だけを保存する。
            $table->string('status', 16)->default('pending'); // 状態の値: pending/processing/succeeded/failed/needs_attention/skipped
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->dateTime('available_at');
            $table->dateTime('locked_at')->nullable();
            $table->string('locked_by', 64)->nullable();
            $table->string('last_error_category', 20)->nullable();
            $table->string('last_error_code', 80)->nullable();
            $table->uuid('correlation_id');
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'available_at']);
            $table->index('provider');
            $table->index('reservation_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_sync_outbox');
    }
};
