<?php

use App\Support\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * @var list<string>
     */
    private const PERMISSIONS = [
        'field_reports.view',
        'field_reports.create',
        'field_reports.update',
        'field_reports.delete',
    ];

    public function up(): void
    {
        $timestamp = now();

        foreach (self::PERMISSIONS as $name) {
            $permission = DB::table('permissions')->where('name', $name);

            if ($permission->exists()) {
                $permission->update([
                    'label' => PermissionCatalog::all()[$name],
                    'updated_at' => $timestamp,
                ]);

                continue;
            }

            DB::table('permissions')->insert([
                'name' => $name,
                'label' => PermissionCatalog::all()[$name],
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        }

        $viewRoleIds = DB::table('permission_role')
            ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->where('permissions.name', 'records.view')
            ->pluck('permission_role.role_id');

        $viewPermissionId = DB::table('permissions')->where('name', 'field_reports.view')->value('id');

        if ($viewPermissionId !== null) {
            foreach ($viewRoleIds as $roleId) {
                DB::table('permission_role')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $viewPermissionId,
                ]);
            }
        }

        $manageRoleIds = DB::table('permission_role')
            ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->where('permissions.name', 'records.export')
            ->pluck('permission_role.role_id');

        $managePermissionIds = DB::table('permissions')
            ->whereIn('name', [
                'field_reports.create',
                'field_reports.update',
                'field_reports.delete',
            ])
            ->pluck('id');

        foreach ($manageRoleIds as $roleId) {
            foreach ($managePermissionIds as $permissionId) {
                DB::table('permission_role')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        }
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')
            ->whereIn('name', self::PERMISSIONS)
            ->pluck('id');

        DB::table('permission_role')
            ->whereIn('permission_id', $permissionIds)
            ->delete();

        DB::table('permissions')
            ->whereIn('id', $permissionIds)
            ->delete();
    }
};
