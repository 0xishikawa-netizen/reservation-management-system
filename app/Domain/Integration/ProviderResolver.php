<?php

declare(strict_types=1);

namespace App\Domain\Integration;

use App\Domain\Integration\Contracts\ReservationProvider;
use App\Domain\Integration\Exception\ProviderConfigurationException;
use Illuminate\Contracts\Container\Container;

/**
 * 現在は active_provider で指定した 1 つの連携先だけを使用する。
 * 複数の連携先を扱えるよう、キーを指定した取得にも対応する。
 */
final class ProviderResolver
{
    /** @var array<string, ReservationProvider> */
    private array $instances = [];

    public function __construct(
        private readonly ProviderRegistry $registry,
        private readonly Container $container,
    ) {}

    public function activeKey(): ?string
    {
        $key = config('reservation_integration.active_provider');
        $key = is_string($key) ? trim($key) : '';

        if ($key === '' || $key === 'null') {
            return null;
        }

        if (! $this->registry->has($key)) {
            // 設定の誤りを見逃さないよう、未登録のキーはエラーにする。
            throw new ProviderConfigurationException("active_provider [{$key}] は未登録です。config を確認してください。");
        }

        return $key;
    }

    public function hasActive(): bool
    {
        return $this->activeKey() !== null;
    }

    /** 有効な連携先を返す。未設定なら例外になるため、呼び出し側で hasActive() を確認する。 */
    public function active(): ReservationProvider
    {
        $key = $this->activeKey();

        if ($key === null) {
            throw new ProviderConfigurationException('有効な予約 Provider が設定されていません。');
        }

        return $this->resolve($key);
    }

    public function resolve(string $key): ReservationProvider
    {
        if (isset($this->instances[$key])) {
            return $this->instances[$key];
        }

        $class = $this->registry->classFor($key);
        $provider = $this->container->make($class);

        if (! $provider instanceof ReservationProvider) {
            throw new ProviderConfigurationException("Provider [{$key}] は ReservationProvider を実装していません。");
        }

        return $this->instances[$key] = $provider;
    }

    /** @return list<string> */
    public function knownKeys(): array
    {
        return $this->registry->keys();
    }
}
