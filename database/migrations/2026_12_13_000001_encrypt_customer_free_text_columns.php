<?php

declare(strict_types=1);

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 顧客の自由記述を暗号化する。健康状態や第三者の氏名が入り得て、検索や並び替えには使わない列。
 */
return new class extends Migration
{
    /** 列名 => 暗号化前の最大文字数 */
    private const COLUMNS = [
        'note' => 1000,
        'acquisition_note' => 100,
        'visit_purpose_note' => 255,
        'referrer_name' => 100,
    ];

    public function up(): void
    {
        // 暗号文は平文より長いので、先に列を広げる。
        Schema::table('customers', function (Blueprint $table): void {
            foreach (array_keys(self::COLUMNS) as $column) {
                $table->text($column)->nullable()->change();
            }
        });

        $this->rewrite(function (string $value): string {
            // 途中で失敗して再実行しても、二重に暗号化しない。
            return $this->decrypted($value) === null ? Crypt::encryptString($value) : $value;
        });
    }

    public function down(): void
    {
        $this->rewrite(fn (string $value): string => $this->decrypted($value) ?? $value);

        Schema::table('customers', function (Blueprint $table): void {
            foreach (self::COLUMNS as $column => $length) {
                $table->string($column, $length)->nullable()->change();
            }
        });
    }

    /** @param  Closure(string): string  $convert */
    private function rewrite(Closure $convert): void
    {
        DB::table('customers')
            ->select(['user_id', ...array_keys(self::COLUMNS)])
            ->orderBy('user_id')
            ->chunkById(200, function ($rows) use ($convert): void {
                foreach ($rows as $row) {
                    $changes = [];

                    foreach (array_keys(self::COLUMNS) as $column) {
                        if ($row->{$column} === null) {
                            continue;
                        }

                        $converted = $convert((string) $row->{$column});

                        if ($converted !== $row->{$column}) {
                            $changes[$column] = $converted;
                        }
                    }

                    if ($changes !== []) {
                        DB::table('customers')->where('user_id', $row->user_id)->update($changes);
                    }
                }
            }, 'user_id');
    }

    private function decrypted(string $value): ?string
    {
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return null;
        }
    }
};
