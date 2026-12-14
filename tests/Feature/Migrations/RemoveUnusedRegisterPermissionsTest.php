<?php

namespace Tests\Feature\Migrations;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RemoveUnusedRegisterPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private const UNUSED_PERMISSIONS = ['add product to ticket', 'apply voucher to ticket'];

    private function migration(): Migration
    {
        $migration = require database_path('migrations/2026_12_14_130453_remove_unused_register_permissions.php');
        assert($migration instanceof Migration);

        return $migration;
    }

    public function test_removes_unused_permissions_and_their_assignments_but_keeps_the_others(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $cashierRole = Role::findByName('cashier');
        $user = User::factory()->create();

        foreach (self::UNUSED_PERMISSIONS as $name) {
            Permission::create(['name' => $name]);
        }
        $cashierRole->givePermissionTo(self::UNUSED_PERMISSIONS);
        $user->givePermissionTo('add product to ticket');

        $this->migration()->up();

        $this->assertDatabaseMissing('permissions', ['name' => 'add product to ticket']);
        $this->assertDatabaseMissing('permissions', ['name' => 'apply voucher to ticket']);
        $this->assertDatabaseCount('model_has_permissions', 0);

        $cashierRole = $cashierRole->fresh();
        $this->assertTrue($cashierRole->hasPermissionTo('create ticket'));
        $this->assertTrue($cashierRole->hasPermissionTo('refund ticket'));
        $this->assertTrue($cashierRole->hasPermissionTo('view register'));
    }

    public function test_does_nothing_when_the_permissions_are_already_gone(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $permissionCount = Permission::count();

        $this->migration()->up();

        $this->assertSame($permissionCount, Permission::count());
    }
}
