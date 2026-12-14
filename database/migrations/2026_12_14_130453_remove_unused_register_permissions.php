<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Permissions that were seeded but never checked anywhere.
     *
     * @var list<string>
     */
    private array $unusedPermissions = [
        'add product to ticket',
        'apply voucher to ticket',
    ];

    /**
     * Remove the unused register permissions and their role/user assignments.
     *
     * The seeder only creates permissions, so dropping them from it leaves
     * the rows behind; this deletes them.
     */
    public function up(): void
    {
        $tableNames = config('permission.table_names');
        $permissionKey = config('permission.column_names.permission_pivot_key') ?? 'permission_id';

        $permissionIds = DB::table($tableNames['permissions'])
            ->whereIn('name', $this->unusedPermissions)
            ->pluck('id');

        if ($permissionIds->isEmpty()) {
            return;
        }

        DB::table($tableNames['role_has_permissions'])->whereIn($permissionKey, $permissionIds)->delete();
        DB::table($tableNames['model_has_permissions'])->whereIn($permissionKey, $permissionIds)->delete();
        DB::table($tableNames['permissions'])->whereIn('id', $permissionIds)->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void {}
};
