<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Auth\Sms\FakeSmsSender;
use App\Domain\Auth\Sms\LogSmsSender;
use App\Domain\Auth\Sms\SmsSender;
use App\Domain\Membership\Gateway\FakeMembershipStripeGateway;
use App\Domain\Membership\Gateway\MembershipStripeGateway;
use App\Domain\Membership\Gateway\StripeApiMembershipGateway;
use App\Domain\Payment\Gateway\FakeStripeGateway;
use App\Domain\Payment\Gateway\StripeApiGateway;
use App\Domain\Payment\Gateway\StripeGateway;
use App\Listeners\AuditAuthEvents;
use App\Models\Customer;
use App\Support\Settings\Settings;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Cashier\Cashier;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * 課金、設定、SMS 送信の実装を登録する。
     */
    public function register(): void
    {
        // Cashier は Stripe の課金契約の記録に使い、業務上の状態は memberships で管理する。
        // Webhook の受信先は POST /stripe/webhook に統一するため、Cashier のルートは登録しない。
        // Cashier v16 はパッケージ内のマイグレーションを自動で読み込まないため、プロジェクトに取り込んだ分だけが実行される。
        // 課金対象のモデルは App\Models\Customer。
        Cashier::ignoreRoutes();
        Cashier::useCustomerModel(Customer::class);

        $this->app->scoped(Settings::class);
        $this->app->alias(Settings::class, 'settings');

        if ($this->app->environment('testing')) {
            $this->app->singleton(FakeStripeGateway::class);
            $this->app->bind(
                StripeGateway::class,
                static fn ($app): StripeGateway => $app->make(FakeStripeGateway::class),
            );

            $this->app->singleton(FakeMembershipStripeGateway::class);
            $this->app->bind(
                MembershipStripeGateway::class,
                static fn ($app): MembershipStripeGateway => $app->make(FakeMembershipStripeGateway::class),
            );
        } else {
            $this->app->singleton(StripeGateway::class, StripeApiGateway::class);
            $this->app->singleton(MembershipStripeGateway::class, StripeApiMembershipGateway::class);
        }

        $this->registerSmsSender();
    }

    /**
     * SMS provider は未契約のため log / fake のみ。
     * 実 provider を追加する際もここだけを変更する（Controller / Service は触らない）。
     */
    private function registerSmsSender(): void
    {
        if ($this->app->environment('testing')) {
            $this->app->singleton(FakeSmsSender::class);
            $this->app->bind(SmsSender::class, static fn ($app): SmsSender => $app->make(FakeSmsSender::class));

            return;
        }

        $driver = (string) config('mfa.sms.driver', 'log');

        $this->app->singleton(SmsSender::class, match ($driver) {
            'log' => LogSmsSender::class,
            default => throw new RuntimeException(
                "未対応の MFA SMS ドライバです: [{$driver}]。実 provider は未契約のため 'log' のみ利用できます。",
            ),
        });
    }

    /**
     * 起動時に Stripe のキーを検査し、認証イベントの監査を登録する。
     */
    public function boot(): void
    {
        self::assertNoStripeLiveKeys();

        Event::subscribe(AuditAuthEvents::class);

        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            if ($event->command === 'backup:run') {
                self::assertBackupWillBeEncrypted();
            }
        });
    }

    /** 本番では、個人情報を含むバックアップを暗号化せずに作らない。 */
    public static function assertBackupWillBeEncrypted(): void
    {
        if (app()->environment('production') && blank(config('backup.backup.password'))) {
            throw new RuntimeException('本番では BACKUP_ARCHIVE_PASSWORD を設定してください。');
        }
    }

    /** このアプリケーションはテストモード専用。どの環境でも本番キーでは起動しない。 */
    public static function assertNoStripeLiveKeys(): void
    {
        foreach ([config('stripe.key'), config('stripe.secret')] as $key) {
            if (Str::startsWith((string) $key, ['pk_live_', 'sk_live_', 'rk_live_'])) {
                throw new RuntimeException('Stripe Live キーは使用できません。');
            }
        }
    }
}
