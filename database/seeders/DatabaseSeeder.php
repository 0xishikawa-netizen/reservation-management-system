<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * アプリケーションの初期データを登録する。
     */
    public function run(): void
    {
        $this->call(RolePermissionSeeder::class);
        $this->call(SettingsSeeder::class);
        $this->call(Phase11MasterSeeder::class);

        // 本番環境で開発用の固定管理者を作成しないよう、
        // ここでの呼び出しと DevelopmentAdminSeeder 内の両方で実行環境を確認する。
        if ($this->container->environment(['local', 'development', 'testing'])) {
            $this->call(DevelopmentAdminSeeder::class);
        }

        // デモデータは local 環境で php artisan db:seed --class=DemoMasterSeeder を実行する。
    }
}
