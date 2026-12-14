<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 双方向の同期で競合したときは双方の予約を上書きせず、管理画面から確認できるよう記録する。
 * 予約内容の比較にはハッシュだけを使い、個人情報をそのまま保存しない。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservation_sync_conflicts', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 32);
            $table->foreignId('reservation_id')->nullable()->constrained('reservations')->nullOnDelete();
            $table->string('external_reservation_id_masked', 32)->nullable();
            $table->string('conflict_type', 32);
            $table->string('app_fingerprint', 64)->nullable();
            $table->string('external_fingerprint', 64)->nullable();
            $table->dateTime('detected_at');
            $table->string('status', 12)->default('open'); // 状態の値: open / resolved / ignored
            $table->string('resolution', 32)->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['provider', 'status']);
            $table->index('reservation_id');
            $table->index(['status', 'detected_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_sync_conflicts');
    }
};
