<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'projects.view' => 'Ver proyectos',
            'projects.create' => 'Crear proyectos',
            'projects.update' => 'Editar proyectos',
            'projects.archive' => 'Archivar y restaurar proyectos',
            'projects.delete' => 'Eliminar proyectos',
            'forms.manage' => 'Administrar formularios',
            'catalogs.manage' => 'Administrar listas reutilizables',
            'records.view' => 'Ver registros de proyectos',
            'records.export' => 'Exportar registros de proyectos',
        ];

        $permissionModels = [];

        foreach ($permissions as $name => $label) {
            $permissionModels[$name] = Permission::updateOrCreate(
                ['name' => $name],
                ['label' => $label],
            );
        }

        $coordinator = Role::updateOrCreate(
            ['name' => 'coordinator'],
            ['label' => 'Coordinador'],
        );

        $coordinator->permissions()->sync([
            $permissionModels['projects.view']->id,
            $permissionModels['projects.create']->id,
            $permissionModels['projects.update']->id,
            $permissionModels['projects.archive']->id,
            $permissionModels['records.view']->id,
            $permissionModels['records.export']->id,
        ]);
    }
}
