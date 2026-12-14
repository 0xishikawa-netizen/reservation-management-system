<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Support\DemoAutofill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DemoAutofillTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(string $password): User
    {
        return User::factory()->create([
            'email' => config('dev_admin.email'),
            'password' => Hash::make($password),
        ]);
    }

    public function test_returns_nothing_outside_local(): void
    {
        $this->createAdmin((string) config('dev_admin.password'));

        foreach (['testing', 'production', 'staging'] as $environment) {
            $this->app['env'] = $environment;

            $this->assertSame([], DemoAutofill::accounts(), $environment);
        }
    }

    public function test_returns_only_accounts_whose_password_matches_in_local(): void
    {
        $this->app['env'] = 'local';
        $admin = $this->createAdmin((string) config('dev_admin.password'));

        $this->assertSame([config('dev_admin.email')], array_column(DemoAutofill::accounts(), 'email'));

        $admin->forceFill(['password' => Hash::make('changed-password')])->save();

        $this->assertSame([], DemoAutofill::accounts());
    }

    public function test_can_be_turned_off(): void
    {
        $this->app['env'] = 'local';
        $this->createAdmin((string) config('dev_admin.password'));
        config(['demo.autofill' => false]);

        $this->assertSame([], DemoAutofill::accounts());
    }
}
