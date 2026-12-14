<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ソーシャルログインに使う外部アカウントとユーザーの対応表。
 *
 * 認証サービスを追加しても users テーブルの列を増やさず、行の追加だけで対応できるようにする。
 * 現在対応しているのは Google のみ。
 *
 * - 同じ外部アカウントを複数のユーザーに連携できないよう、provider と provider_user_id の組み合わせを
 *     一意にする。メールアドレスはアカウントの識別には使わない。
 * - ログインにのみ使うため、OAuth のアクセストークンや更新トークンは保存しない。
 * - provider_email は「連携時点で IdP が返した検証済みメール」の記録用（照合には使わない）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_social_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 32);
            $table->string('provider_user_id', 191);
            $table->string('provider_email', 255)->nullable();
            $table->timestamps();

            // 同じ外部アカウントを複数のユーザーに連携させない。
            $table->unique(['provider', 'provider_user_id']);
            // 古いアカウントとの連携が残らないよう、ユーザーごとに
            // 同じ認証サービスで連携できるアカウントを一つに限る。
            $table->unique(['user_id', 'provider']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_social_accounts');
    }
};
