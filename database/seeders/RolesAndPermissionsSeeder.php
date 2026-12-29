<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissionModels = [];

        foreach (PermissionCatalog::all() as $name => $label) {
            $permissionModels[$name] = Permission::updateOrCreate(
                ['name' => $name],
                ['label' => $label],
            );
        }

        $coordinator = Role::query()->firstOrNew(['name' => 'coordinator']);
        $coordinator->label = 'Coordinador';
        $coordinator->save();

        if (! $coordinator->wasRecentlyCreated) {
            return;
        }

        $coordinator->permissions()->sync([
            $permissionModels['projects.view']->id,
            $permissionModels['projects.create']->id,
            $permissionModels['projects.update']->id,
            $permissionModels['projects.archive']->id,
            $permissionModels['projects.team.manage']->id,
            $permissionModels['projects.devices.manage']->id,
            $permissionModels['projects.workers.manage']->id,
            $permissionModels['forms.manage']->id,
            $permissionModels['records.view']->id,
            $permissionModels['records.export']->id,
        ]);
    }
}
