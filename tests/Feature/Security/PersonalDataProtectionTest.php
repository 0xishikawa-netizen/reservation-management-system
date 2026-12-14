<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Actions\Customer\AnonymizeCustomer;
use App\Actions\Customer\CreateProvisionalCustomer;
use App\Actions\Customer\UpdateCustomerKarte;
use App\Actions\Customer\UpdateCustomerProfile;
use App\Domain\Reservation\GuestReservationTokenService;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\Staff;
use App\Providers\AppServiceProvider;
use App\Queries\CustomerLookupQuery;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

final class PersonalDataProtectionTest extends TestCase
{
    // 列の型を変えるマイグレーションを戻すテストがあるため、transaction で包まない。
    use DatabaseMigrations;

    private const FREE_TEXT = [
        'note' => '腰に違和感',
        'acquisition_note' => '知人の紹介',
        'visit_purpose_note' => '姿勢を整えたい',
        'referrer_name' => '架空 太郎',
    ];

    public function test_free_text_is_stored_encrypted_and_read_back_as_is(): void
    {
        $customer = Customer::factory()->create(self::FREE_TEXT);

        $row = DB::table('customers')->where('user_id', $customer->user_id)->first();

        foreach (self::FREE_TEXT as $column => $plain) {
            $this->assertStringNotContainsString($plain, (string) $row->{$column});
            $this->assertSame($plain, Crypt::decryptString($row->{$column}));
            $this->assertSame($plain, $customer->fresh()->{$column});
        }
    }

    public function test_migration_encrypts_existing_rows_once_and_can_be_reverted(): void
    {
        $migration = require database_path('migrations/2026_12_13_000001_encrypt_customer_free_text_columns.php');
        $customer = Customer::factory()->create();
        $longNote = str_repeat('長', 1000);
        $migration->down();
        DB::table('customers')->where('user_id', $customer->user_id)->update(['note' => $longNote]);

        $migration->up();
        // 再実行しても二重に暗号化しない。
        $migration->up();
        $this->assertSame($longNote, $customer->fresh()->note);

        $migration->down();
        $this->assertSame($longNote, DB::table('customers')->where('user_id', $customer->user_id)->value('note'));

        $migration->up();
    }

    public function test_anonymizing_removes_identifying_data_but_keeps_business_records(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $customer = Customer::factory()->create([...self::FREE_TEXT, 'phone' => '090-0000-0000', 'birthday' => '1990-01-01']);
        $email = $customer->user->email;
        $reservation = Reservation::factory()->create([
            'customer_id' => $customer->user_id,
            'starts_at' => now()->subMonth(),
            'ends_at' => now()->subMonth()->addHour(),
            'notes' => '連絡先を含むメモ',
            'cancel_reason' => '本人の事情を書いた理由',
        ]);

        app(AnonymizeCustomer::class)->execute($customer);

        $customer->refresh();
        $user = $customer->user->refresh();
        $this->assertNotSame($email, $user->email);
        $this->assertNull($user->password);
        $this->assertFalse((bool) $user->is_active);
        foreach (['phone', 'phone_hmac', 'birthday', 'note', 'acquisition_note', 'visit_purpose_note', 'referrer_name'] as $column) {
            $this->assertNull($customer->getRawOriginal($column), $column);
        }
        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'notes' => null, 'cancel_reason' => null]);
    }

    public function test_anonymized_customer_cannot_be_reached_again(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $customer = Customer::factory()->create();
        $reservation = Reservation::factory()->create([
            'customer_id' => $customer->user_id,
            'starts_at' => now()->subMonth(),
            'ends_at' => now()->subMonth()->addHour(),
        ]);
        $token = app(GuestReservationTokenService::class)->issue($reservation);

        app(AnonymizeCustomer::class)->execute($customer);

        $this->assertNull(app(GuestReservationTokenService::class)->resolve(...explode('.', $token, 2)));
        $this->assertSame([], app(CustomerLookupQuery::class)->search('削除済み'));
        $this->assertNotNull($customer->fresh()->anonymized_at);
    }

    public function test_discarding_keeps_a_customer_whose_reservation_was_saved(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $action = app(CreateProvisionalCustomer::class);
        $customer = $action->executeGuest(['name' => '架空 花子', 'phone' => '090-0000-0000']);
        Reservation::factory()->create(['customer_id' => $customer->user_id]);

        $action->discard($customer);

        $this->assertDatabaseHas('customers', ['user_id' => $customer->user_id]);
    }

    public function test_customer_with_an_upcoming_reservation_is_not_anonymized(): void
    {
        $customer = Customer::factory()->create();
        Reservation::factory()->create([
            'customer_id' => $customer->user_id,
            'starts_at' => now()->addWeek(),
            'ends_at' => now()->addWeek()->addHour(),
        ]);

        $this->expectException(RuntimeException::class);
        app(AnonymizeCustomer::class)->execute($customer);
    }

    public function test_staff_account_is_not_anonymized(): void
    {
        $staff = Staff::factory()->create();
        $customer = Customer::factory()->create(['user_id' => $staff->user_id]);

        $this->expectException(RuntimeException::class);
        app(AnonymizeCustomer::class)->execute($customer);
    }

    public function test_no_personal_data_is_offered_to_stripe(): void
    {
        $customer = Customer::factory()->create(['phone' => '090-0000-0000']);

        $this->assertNull($customer->stripeName());
        $this->assertNull($customer->stripeEmail());
        $this->assertNull($customer->stripePhone());
    }

    public function test_unencrypted_backup_is_refused_in_production(): void
    {
        config()->set('backup.backup.password', null);
        $this->app->detectEnvironment(fn (): string => 'production');

        try {
            AppServiceProvider::assertBackupWillBeEncrypted();
            $this->fail('暗号化しないバックアップを許可しました。');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        } finally {
            $this->app->detectEnvironment(fn (): string => 'testing');
        }
    }

    public function test_an_anonymized_customer_cannot_be_written_back(): void
    {
        $customer = Customer::factory()->create();
        $customer->forceFill(['anonymized_at' => now()])->save();

        foreach ([
            fn () => app(UpdateCustomerProfile::class)->execute($customer, ['name' => '復元 太郎', 'note' => 'メモ']),
            fn () => app(UpdateCustomerKarte::class)->execute($customer, ['referrer_name' => '復元 花子'], null),
        ] as $write) {
            try {
                $write();
                $this->fail('匿名化した顧客へ書き込めました。');
            } catch (ValidationException) {
                // 書き戻しは拒否される。
            }
        }

        $this->assertNull($customer->refresh()->note);
        $this->assertNull($customer->referrer_name);
        $this->assertNotSame('復元 太郎', $customer->user->name);
    }

    public function test_a_broken_encrypted_value_is_an_error_and_is_not_shown_as_is(): void
    {
        $customer = Customer::factory()->create();
        DB::table('customers')->where('user_id', $customer->user_id)->update(['note' => '暗号化されていない値']);

        $this->expectException(DecryptException::class);
        $customer->refresh()->note;
    }
}
