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
            $permission = DB::table('permissions')->where('name', $name);

            if ($permission->exists()) {
                $permission->update([
                    'label' => $label,
                    'updated_at' => $timestamp,
                ]);

                continue;
            }

            DB::table('permissions')->insert([
                'name' => $name,
                'label' => $label,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        }

        $updatePermissionId = DB::table('permissions')
            ->where('name', 'projects.update')
            ->value('id');

        if ($updatePermissionId === null) {
            return;
        }

        $roleIds = DB::table('permission_role')
            ->where('permission_id', $updatePermissionId)
            ->pluck('role_id');

        $newPermissionIds = DB::table('permissions')
            ->whereIn('name', [
                'projects.team.manage',
                'projects.devices.manage',
                'projects.workers.manage',
            ])
            ->pluck('id');

        foreach ($roleIds as $roleId) {
            foreach ($newPermissionIds as $permissionId) {
                DB::table('permission_role')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Los permisos pueden estar asignados a roles creados por el usuario.
    }
};
