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
        'forms' => [
            'label' => 'Formularios',
            'permissions' => [
                'forms.manage' => 'Administrar formularios',
            ],
        ],
        'devices' => [
            'label' => 'Celulares',
            'permissions' => [
                'devices.view' => 'Ver celulares',
                'devices.manage' => 'Administrar celulares y asignar proyectos',
            ],
        ],
        'workers' => [
            'label' => 'Trabajadores',
            'permissions' => [
                'workers.view' => 'Ver trabajadores',
                'workers.manage' => 'Administrar trabajadores y asignar proyectos',
            ],
        ],
        'records' => [
            'label' => 'Registros',
            'permissions' => [
                'records.view' => 'Ver registros de proyectos',
                'records.export' => 'Exportar registros de proyectos',
            ],
        ],
        'field_reports' => [
            'label' => 'Reportes de registros de campo',
            'permissions' => [
                'field_reports.view' => 'Ver reportes de registros de campo',
                'field_reports.create' => 'Crear reportes de registros de campo',
                'field_reports.update' => 'Editar reportes de registros de campo',
                'field_reports.delete' => 'Eliminar reportes de registros de campo',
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
