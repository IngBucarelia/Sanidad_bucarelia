<?php

use App\Support\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $timestamp = now();

        foreach (PermissionCatalog::all() as $name => $label) {
            DB::table('permissions')->insertOrIgnore([
                'name' => $name,
                'label' => $label,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
            DB::table('permissions')->where('name', $name)->update([
                'label' => $label,
                'updated_at' => $timestamp,
            ]);
        }

        $this->copyPermissionRoles('projects.devices.manage', ['devices.view', 'devices.manage']);
        $this->copyPermissionRoles('projects.workers.manage', ['workers.view', 'workers.manage']);

        $updatePermissionId = DB::table('permissions')
            ->where('name', 'projects.update')
            ->value('id');
        $globalPermissionIds = DB::table('permissions')
            ->whereIn('name', ['devices.view', 'devices.manage', 'workers.view', 'workers.manage'])
            ->pluck('id');

        if ($updatePermissionId !== null) {
            $roleIds = DB::table('permission_role')
                ->where('permission_id', $updatePermissionId)
                ->pluck('role_id');

            foreach ($roleIds as $roleId) {
                foreach ($globalPermissionIds as $permissionId) {
                    DB::table('permission_role')->insertOrIgnore([
                        'role_id' => $roleId,
                        'permission_id' => $permissionId,
                    ]);
                }
            }
        }

        $obsoleteIds = DB::table('permissions')
            ->whereIn('name', ['projects.devices.manage', 'projects.workers.manage'])
            ->pluck('id');

        DB::table('permission_role')->whereIn('permission_id', $obsoleteIds)->delete();
        DB::table('permissions')->whereIn('id', $obsoleteIds)->delete();
    }

    public function down(): void
    {
        // Los permisos se conservan para no retirar accesos configurados por el administrador.
    }

    private function copyPermissionRoles(string $source, array $targets): void
    {
        $sourceId = DB::table('permissions')->where('name', $source)->value('id');
        if ($sourceId === null) {
            return;
        }

        $targetIds = DB::table('permissions')->whereIn('name', $targets)->pluck('id');
        $roleIds = DB::table('permission_role')->where('permission_id', $sourceId)->pluck('role_id');

        foreach ($roleIds as $roleId) {
            foreach ($targetIds as $targetId) {
                DB::table('permission_role')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $targetId,
                ]);
            }
        }
    }
};
