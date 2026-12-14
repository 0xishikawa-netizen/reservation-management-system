<?php

declare(strict_types=1);

namespace App\Domain\Integration;

use App\Domain\Integration\Exception\ProviderConfigurationException;
use App\Domain\Integration\Provider\MockReservationStore;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\ServiceProvider;

/**
 * 外部予約の連携先と取込状態をサービスコンテナに登録する。
 */
final class IntegrationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ProviderRegistry::class);
        $this->app->singleton(ProviderResolver::class, function (Container $app): ProviderResolver {
            return new ProviderResolver($app->make(ProviderRegistry::class), $app);
        });

        // テストで指定した応答を模擬サービスから参照できるよう、プロセス内でストアを共有する。
        $this->app->singleton(MockReservationStore::class);
        $this->app->singleton(IntegrationContext::class);
    }

    /**
     * 予約処理の途中で設定エラーが発生しないよう、起動時に設定を検証する。
     */
    public function boot(): void
    {
        // テストでは設定を差し替えて検証するため、起動時の検証を省略する。
        if ($this->app->runningUnitTests()) {
            return;
        }

        $key = config('reservation_integration.active_provider');
        $key = is_string($key) ? trim($key) : '';

        if ($key !== '' && $key !== 'null') {
            $registry = $this->app->make(ProviderRegistry::class);

            if (! $registry->has($key)) {
                throw new ProviderConfigurationException(
                    "reservation_integration.active_provider [{$key}] は未登録です。config / env を確認してください。",
                );
            }

            // 対応しているのは、予約を先に確定して非同期で外部へ送る方式（authority=local）のみ。
            // 外部への登録成功を待って予約を確定する方式は未実装。
            if (config('reservation.authority', 'local') !== 'local') {
                throw new ProviderConfigurationException(
                    'RESERVATION_AUTHORITY が local 以外です。Phase 9 の外部予約連携は authority=local のみ対応します（Phase 10）。',
                );
            }

            // 本番環境では模擬サービスを使えないようにする。
            if ($key === 'mock' && $this->app->environment('production')) {
                throw new ProviderConfigurationException('production で mock provider は使用できません。');
            }
        }
    }
}
