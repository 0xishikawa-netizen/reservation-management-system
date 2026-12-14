<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 内部 ID と区別するため、会員番号を member_no に保存する。
 *
 * 会員番号は user_id を 6 桁にゼロ埋めし、先頭に MBR を付けて作る。
 * user_id は一意なので、同時登録でも採番専用のテーブルを必要としない。
 * Customer モデルの creating フックで一度だけ設定し、以後は変更しない。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->char('member_no', 10)->nullable()->after('user_id');
        });

        // 既存の顧客にも同じ規則で会員番号を割り当てる。
        DB::table('customers')->orderBy('user_id')->select(['user_id'])->chunkById(500, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('customers')
                    ->where('user_id', $row->user_id)
                    ->update(['member_no' => 'MBR'.str_pad((string) $row->user_id, 6, '0', STR_PAD_LEFT)]);
            }
        }, 'user_id');

        Schema::table('customers', function (Blueprint $table): void {
            $table->char('member_no', 10)->nullable(false)->change();
        });

        Schema::table('customers', function (Blueprint $table): void {
            $table->unique('member_no');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropUnique(['member_no']);
            $table->dropColumn('member_no');
        });
    }
};
