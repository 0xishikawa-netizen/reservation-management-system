<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 表示用の末尾 4 文字だけでは異なる予約を区別できないため、外部予約の識別用ハッシュも保存する。
 * 同じ競合がすでに記録されているかを、並行処理時も含めて判定するために使う。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservation_sync_conflicts', function (Blueprint $table): void {
            $table->string('external_ref_hash', 64)->nullable()->after('external_reservation_id_masked');
            $table->index(['provider', 'external_ref_hash']);
        });

        Schema::table('reservation_provider_mappings', function (Blueprint $table): void {
            // 順序比較の材料（Provider が返せば保存・単調増加検証に使う）。
            $table->string('external_version', 64)->nullable()->after('external_updated_at');
        });
    }

    public function down(): void
    {
        Schema::table('reservation_sync_conflicts', function (Blueprint $table): void {
            $table->dropIndex(['provider', 'external_ref_hash']);
            $table->dropColumn('external_ref_hash');
        });
        Schema::table('reservation_provider_mappings', function (Blueprint $table): void {
            $table->dropColumn('external_version');
        });
    }
};
