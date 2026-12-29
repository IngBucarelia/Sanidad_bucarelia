<?php

namespace App\Support;

final class PermissionCatalog
{
    /**
     * @var array<string, array{label: string, permissions: array<string, string>}>
     */
    private const GROUPS = [
        'projects' => [
            'label' => 'Proyectos',
            'permissions' => [
                'projects.view' => 'Ver proyectos',
                'projects.create' => 'Crear proyectos',
                'projects.update' => 'Editar proyectos',
                'projects.archive' => 'Archivar y restaurar proyectos',
                'projects.delete' => 'Eliminar proyectos',
            ],
        ],
        'project-team' => [
            'label' => 'Equipo del proyecto',
            'permissions' => [
                'projects.team.manage' => 'Administrar integrantes del proyecto',
            ],
        ],
        'forms' => [
            'label' => 'Formularios',
            'permissions' => [
                'forms.manage' => 'Administrar formularios',
            ],
        ],
        'devices' => [
            'label' => 'Celulares',
            'permissions' => [
                'projects.devices.manage' => 'Administrar celulares conectados',
            ],
        ],
        'workers' => [
            'label' => 'Trabajadores',
            'permissions' => [
                'projects.workers.manage' => 'Administrar catálogo de trabajadores',
            ],
        ],
        'records' => [
            'label' => 'Registros',
            'permissions' => [
                'records.view' => 'Ver registros de proyectos',
                'records.export' => 'Exportar registros de proyectos',
            ],
        ],
        'catalogs' => [
            'label' => 'Catálogos',
            'permissions' => [
                'catalogs.view' => 'Ver catálogos',
                'catalogs.create' => 'Crear catálogos',
                'catalogs.update' => 'Editar catálogos',
                'catalogs.delete' => 'Eliminar catálogos',
                'catalogs.manage' => 'Administrar catálogos (acceso completo heredado)',
            ],
        ],
        'users' => [
            'label' => 'Usuarios',
            'permissions' => [
                'users.view' => 'Ver usuarios',
                'users.create' => 'Crear usuarios',
                'users.update' => 'Editar usuarios',
                'users.assign_roles' => 'Asignar y cambiar roles de usuarios',
                'users.toggle_active' => 'Activar y desactivar usuarios',
                'users.delete' => 'Eliminar usuarios',
                'users.restore' => 'Restaurar usuarios',
            ],
        ],
        'roles' => [
            'label' => 'Roles y permisos',
            'permissions' => [
                'roles.view' => 'Ver roles y permisos',
                'roles.create' => 'Crear roles',
                'roles.update' => 'Editar roles y sus permisos',
                'roles.delete' => 'Eliminar roles sin usuarios asignados',
            ],
        ],
    ];

    /**
     * @return array<string, array{label: string, permissions: array<string, string>}>
     */
    public static function groups(): array
    {
        return self::GROUPS;
    }

    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        $permissions = [];

        foreach (self::GROUPS as $group) {
            $permissions = array_merge($permissions, $group['permissions']);
        }

        return $permissions;
    }
}
