<?php

namespace Tests\Feature\Migrations;

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AddTwoFactorColumnsToUsersTableTest extends TestCase
{
    use RefreshDatabase;

    private const COLUMNS = ['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at'];

    private function migration(): Migration
    {
        $migration = require database_path('migrations/2026_12_12_193857_add_two_factor_columns_to_users_table.php');
        assert($migration instanceof Migration);

        return $migration;
    }

    public function test_existing_users_are_kept_and_start_without_two_factor(): void
    {
        $migration = $this->migration();
        $migration->down();

        try {
            $this->assertFalse(Schema::hasColumns('users', self::COLUMNS));

            $user = User::withoutEvents(fn (): User => User::forceCreate([
                'name' => 'Existing User',
                'email' => 'existing@example.com',
                'password' => 'hashed-password',
            ]));
        } finally {
            $migration->up();
        }

        $this->assertTrue(Schema::hasColumns('users', self::COLUMNS));
        $user = $user->fresh();
        $this->assertSame('existing@example.com', $user->email);
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_recovery_codes);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertFalse($user->hasEnabledTwoFactorAuthentication());
    }

    public function test_running_the_migration_again_keeps_existing_two_factor_data(): void
    {
        $user = User::factory()->create();
        $secret = $user->two_factor_secret;

        $this->migration()->up();

        $this->assertSame($secret, $user->fresh()->two_factor_secret);
        $this->assertTrue($user->fresh()->hasEnabledTwoFactorAuthentication());
    }
}
