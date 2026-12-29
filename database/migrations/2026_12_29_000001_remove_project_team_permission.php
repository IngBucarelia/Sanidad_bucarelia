<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permissionId = DB::table('permissions')
            ->where('name', 'projects.team.manage')
            ->value('id');

        if ($permissionId === null) {
            return;
        }

        DB::table('permission_role')
            ->where('permission_id', $permissionId)
            ->delete();

        DB::table('permissions')
            ->where('id', $permissionId)
            ->delete();
    }

    public function down(): void
    {
        DB::table('permissions')->insertOrIgnore([
            'name' => 'projects.team.manage',
            'label' => 'Administrar integrantes del proyecto',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
