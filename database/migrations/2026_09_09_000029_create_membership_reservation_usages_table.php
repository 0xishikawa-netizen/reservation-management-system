<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * membership_reservation_usages（1 予約 = 1 行）。
 * 予約時の対象期間と無断キャンセル時の扱いを記録する。
 * 設定の変更や契約期間の更新が既存予約にさかのぼって適用されるのを防ぐ。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_reservation_usages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reservation_id')->unique()->constrained('reservations')->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained('memberships')->restrictOnDelete();
            $table->date('period_start'); // RESERVE 時の期。期またぎ判定に使う。
            $table->string('no_show_policy', 12); // 予約時の扱いを consume または restore で保存する。
            $table->string('status', 12)->default('reserved'); // 状態の値: reserved / released / consumed。
            $table->dateTime('reserved_at');
            $table->dateTime('released_at')->nullable();
            $table->dateTime('consumed_at')->nullable();
            $table->timestamps();

            $table->index('membership_id');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_reservation_usages');
    }
};
