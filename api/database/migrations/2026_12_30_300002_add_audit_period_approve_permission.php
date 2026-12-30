<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Final finish (D97 P53, L342.1): `audit.periods.approve`, the Executive Treasurer's approval or
 * return of an auditor's "Audited" mark, granted to the `executive_treasurer` role of every
 * conference. Frozen constants (no app code); `Access::grants()` carries the same line.
 */
return new class extends Migration
{
    private const PERMISSION = 'audit.periods.approve';

    private const ROLES = ['executive_treasurer'];

    public function up(): void
    {
        if (! DB::table('permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->exists()) {
            DB::table('permissions')->insert(['name' => self::PERMISSION, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        }
        $permissionId = DB::table('permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->value('id');
        foreach (DB::table('roles')->whereIn('name', self::ROLES)->pluck('id') as $roleId) {
            if (! DB::table('role_has_permissions')->where('role_id', $roleId)->where('permission_id', $permissionId)->exists()) {
                DB::table('role_has_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->value('id');
        if ($permissionId !== null) {
            DB::table('role_has_permissions')->where('permission_id', $permissionId)->delete();
            DB::table('model_has_permissions')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
