@php
    $collapsible = $collapsible ?? false;
    $canViewProjects = auth()->user()?->can('viewAny', \App\Models\Project::class) ?? false;
    $canViewUsers = auth()->user()?->can('viewAny', \App\Models\User::class) ?? false;
    $canViewCatalogs = auth()->user()?->can('viewAny', \App\Models\Catalog::class) ?? false;
    $canViewRoles = auth()->user()?->can('viewAny', \App\Models\Role::class) ?? false;
    $canViewFieldReports = auth()->user()?->can('viewAny', \App\Models\FieldReport::class) ?? false;
    $canViewWorkers = auth()->user()?->can('viewAny', \App\Models\Worker::class) ?? false;
    $canViewDevices = auth()->user()?->can('viewAny', \App\Models\Device::class) ?? false;

    $sections = array_filter([
        'Principal' => [
            [
                'label' => 'Panel',
                'route' => 'dashboard',
                'active' => request()->routeIs('dashboard'),
                'icon' => 'home',
            ],
        ],
        'Módulos' => array_values(array_filter([
            $canViewProjects ? [
                'label' => 'Proyectos',
                'route' => 'projects.index',
                'active' => request()->routeIs('projects.*'),
                'icon' => 'projects',
            ] : null,
            $canViewFieldReports ? [
                'label' => 'Registros de campo',
                'route' => 'field-records.index',
                'active' => request()->routeIs('field-records.*', 'field-reports.*'),
                'icon' => 'clipboard',
            ] : null,
            $canViewWorkers ? [
                'label' => 'Trabajadores',
                'route' => 'workers.index',
                'active' => request()->routeIs('workers.*'),
                'icon' => 'workers',
            ] : null,
            $canViewDevices ? [
                'label' => 'Celulares',
                'route' => 'devices.index',
                'active' => request()->routeIs('devices.*'),
                'icon' => 'devices',
            ] : null,
        ])),
        'Administración' => array_values(array_filter([
            $canViewCatalogs ? [
                'label' => 'Catálogos',
                'route' => 'catalogs.index',
                'active' => request()->routeIs('catalogs.*'),
                'icon' => 'catalog',
            ] : null,
            $canViewUsers ? [
                'label' => 'Usuarios',
                'route' => 'users.index',
                'active' => request()->routeIs('users.*'),
                'icon' => 'users',
            ] : null,
            $canViewRoles ? [
                'label' => 'Roles y permisos',
                'route' => 'roles.index',
                'active' => request()->routeIs('roles.*'),
                'icon' => 'roles',
            ] : null,
        ])),
    ]);
@endphp

<div class="space-y-5">
    @foreach ($sections as $sectionTitle => $items)
        <div>
            @if ($collapsible)
                <p x-show="!sidebarCollapsed" x-cloak class="px-3 pb-2 text-[11px] font-semibold uppercase tracking-[0.18em] text-white/40">
                    {{ $sectionTitle }}
                </p>
                <div x-show="sidebarCollapsed" x-cloak class="mx-auto mb-2 h-px w-8 bg-white/10" aria-hidden="true"></div>
            @else
                <p class="px-3 pb-2 text-[11px] font-semibold uppercase tracking-[0.18em] text-white/40">
                    {{ $sectionTitle }}
                </p>
            @endif

            <ul class="space-y-1">
                @foreach ($items as $item)
                    <li>
                        @if (! empty($item['disabled']))
                            <span
                                class="flex cursor-not-allowed items-center gap-3 rounded-2xl px-3 py-2.5 text-sm font-medium text-white/35"
                                @if ($collapsible) :class="sidebarCollapsed ? 'justify-center' : ''" @endif
                                aria-disabled="true"
                                title="{{ $item['label'] }} (próximamente)"
                            >
                                <span class="shrink-0" aria-hidden="true">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                        @switch($item['icon'])
                                            @case('clipboard')
                                                <path d="M15.666 3.888A2.25 2.25 0 0 0 13.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612v0a.75.75 0 0 1-.75.75H9a.75.75 0 0 1-.75-.75v0c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 0 1-2.25 2.25H6.75A2.25 2.25 0 0 1 4.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 0 1 1.927-.184" />
                                                @break
                                            @case('users')
                                            @case('workers')
                                                <path d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                                                @break
                                            @case('devices')
                                                <rect x="7.5" y="2.25" width="9" height="19.5" rx="2.25" />
                                                <path d="M10.5 5.25h3M10.5 18.75h3" />
                                                @break
                                            @case('roles')
                                                <path d="M12 2.25 4.5 5.625v5.505c0 4.955 3.015 8.55 7.5 10.62 4.485-2.07 7.5-5.665 7.5-10.62V5.625L12 2.25Z" />
                                                <path d="m9 12 2.05 2.05L15.75 9.3" />
                                                @break
                                        @endswitch
                                    </svg>
                                </span>

                                @if ($collapsible)
                                    <span x-show="!sidebarCollapsed" x-cloak class="truncate">{{ $item['label'] }}</span>
                                    <span x-show="!sidebarCollapsed" x-cloak class="ml-auto rounded-full bg-white/10 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-white/50">
                                        Pronto
                                    </span>
                                    <span x-show="sidebarCollapsed" x-cloak class="sr-only">{{ $item['label'] }} (próximamente)</span>
                                @else
                                    <span class="truncate">{{ $item['label'] }}</span>
                                    <span class="ml-auto rounded-full bg-white/10 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-white/50">
                                        Pronto
                                    </span>
                                @endif
                            </span>
                        @else
                            <a
                                href="{{ route($item['route']) }}"
                                wire:navigate
                                @if ($item['active']) aria-current="page" @endif
                                class="flex items-center gap-3 rounded-2xl px-3 py-2.5 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-accent {{ $item['active'] ? 'bg-white/10 text-accent shadow-soft-sm ring-1 ring-accent/20' : 'text-white/75 hover:bg-white/5 hover:text-white' }}"
                                @if ($collapsible) :class="sidebarCollapsed ? 'justify-center' : ''" @endif
                                title="{{ $item['label'] }}"
                            >
                                <span class="shrink-0" aria-hidden="true">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                        @switch($item['icon'])
                                            @case('home')
                                                <path d="m2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" />
                                                @break
                                            @case('projects')
                                                <path d="M3.75 6.75c0-.99.81-1.8 1.8-1.8h3.94c.6 0 1.17.24 1.59.66l1.56 1.56c.42.42.99.66 1.59.66h5.02c.99 0 1.8.81 1.8 1.8v7.62c0 .99-.81 1.8-1.8 1.8H5.55c-.99 0-1.8-.81-1.8-1.8V6.75Z" />
                                                @break
                                            @case('clipboard')
                                                <path d="M15.666 3.888A2.25 2.25 0 0 0 13.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612a.75.75 0 0 1-.75.75H9a.75.75 0 0 1-.75-.75c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 0 1-2.25 2.25H6.75A2.25 2.25 0 0 1 4.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 0 1 1.927-.184" />
                                                @break
                                            @case('workers')
                                                <path d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                                                @break
                                            @case('devices')
                                                <rect x="7.5" y="2.25" width="9" height="19.5" rx="2.25" />
                                                <path d="M10.5 5.25h3M10.5 18.75h3" />
                                                @break
                                            @case('catalog')
                                                <path d="M4.5 5.25A1.5 1.5 0 0 1 6 3.75h11.25A1.5 1.5 0 0 1 18.75 5.25v13.5H6a1.5 1.5 0 0 1-1.5-1.5V5.25Zm3 .75h8.25M7.5 9h8.25M7.5 12h8.25M7.5 15h5.25" />
                                                @break
                                            @case('users')
                                                <path d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                                                @break
                                            @case('roles')
                                                <path d="M12 2.25 4.5 5.625v5.505c0 4.955 3.015 8.55 7.5 10.62 4.485-2.07 7.5-5.665 7.5-10.62V5.625L12 2.25Z" />
                                                <path d="m9 12 2.05 2.05L15.75 9.3" />
                                                @break
                                        @endswitch
                                    </svg>
                                </span>

                                @if ($collapsible)
                                    <span x-show="!sidebarCollapsed" x-cloak class="truncate">{{ $item['label'] }}</span>
                                    <span x-show="sidebarCollapsed" x-cloak class="sr-only">{{ $item['label'] }}</span>
                                @else
                                    <span class="truncate">{{ $item['label'] }}</span>
                                @endif
                            </a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</div>
