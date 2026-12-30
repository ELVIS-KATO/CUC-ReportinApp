<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Final finish (D101 Q33, L341.8, L342.3): system owners read every report's content, members'
 * giving by name included, read-only, under the D2 guard and the giving audit. The global
 * `system_owner` role (no conference) gains three read permissions; nothing that writes. Frozen
 * constants (no app code); `Access::grants()` carries the same lines.
 */
return new class extends Migration
{
    private const ROLE = 'system_owner';

    private const PERMISSIONS = ['reports.view.all', 'reports.export', 'giving.view'];

    public function up(): void
    {
        $roleIds = DB::table('roles')->where('name', self::ROLE)->where('guard_name', 'web')->pluck('id');
        foreach (self::PERMISSIONS as $permission) {
            $permissionId = DB::table('permissions')->where('name', $permission)->where('guard_name', 'web')->value('id');
            if ($permissionId === null) {
                continue; // a fresh database: the seeder grants them from Access::grants()
            }
            foreach ($roleIds as $roleId) {
                if (! DB::table('role_has_permissions')->where('role_id', $roleId)->where('permission_id', $permissionId)->exists()) {
                    DB::table('role_has_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId]);
                }
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $roleIds = DB::table('roles')->where('name', self::ROLE)->where('guard_name', 'web')->pluck('id');
        $permissionIds = DB::table('permissions')->whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->pluck('id');
        DB::table('role_has_permissions')->whereIn('role_id', $roleIds)->whereIn('permission_id', $permissionIds)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
