<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table): void {
            // 解約予約と再開の操作 ID。完了するまで同じ値を使い、再試行が二重の操作にならないようにする。
            $table->char('toggle_operation_id', 36)->nullable();
            $table->string('toggle_operation', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('memberships', function (Blueprint $table): void {
            $table->dropColumn(['toggle_operation_id', 'toggle_operation']);
        });
    }
};
