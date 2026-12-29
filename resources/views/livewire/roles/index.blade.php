<div
    x-data="{}"
    x-on:open-role-form.window="$dispatch('open-modal', 'role-form')"
    x-on:close-role-form.window="$dispatch('close-modal', 'role-form')"
    x-on:open-delete-role-modal.window="$dispatch('open-modal', 'delete-role-modal')"
    x-on:close-delete-role-modal.window="$dispatch('close-modal', 'delete-role-modal')"
    class="space-y-6"
>
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="max-w-2xl">
            <p class="text-sm font-semibold uppercase tracking-[0.18em] text-primary">Administración</p>
            <h2 class="mt-1 text-2xl font-bold tracking-tight text-text sm:text-3xl">Roles y permisos</h2>
            <p class="mt-2 text-sm leading-relaxed text-text/65">
                Define qué módulos y acciones puede usar cada rol. El administrador conserva acceso total.
            </p>
        </div>

        @can('create', \App\Models\Role::class)
            <x-button wire:click="openCreateModal" wire:loading.attr="disabled" wire:target="openCreateModal">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                </svg>
                Nuevo rol
            </x-button>
        @endcan
    </div>

    @if ($feedbackMessage !== '')
        <x-alert
            wire:key="roles-feedback-{{ $feedbackKey }}"
            :variant="$feedbackType === 'error' ? 'danger' : 'success'"
            :title="$feedbackType === 'error' ? 'No se pudo completar la acción' : 'Operación exitosa'"
            dismissible
        >
            {{ $feedbackMessage }}
        </x-alert>
    @endif

    <x-card padding="p-4 sm:p-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <div class="flex-1">
                <x-input
                    name="search"
                    label="Buscar rol"
                    placeholder="Nombre o identificador"
                    wire:model.live.debounce.300ms="search"
                    autocomplete="off"
                />
            </div>

            @if ($hasSearch)
                <x-button variant="secondary" wire:click="$set('search', '')">
                    Limpiar búsqueda
                </x-button>
            @endif
        </div>
    </x-card>

    @if ($roles->isEmpty())
        <x-card padding="px-6 py-14 text-center">
            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-background text-primary" aria-hidden="true">
                <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 15.75a6.75 6.75 0 1 0 0-13.5 6.75 6.75 0 0 0 0 13.5Z" />
                    <path d="M3.75 21.75a8.25 8.25 0 0 1 16.5 0" />
                </svg>
            </span>
            <h3 class="mt-4 text-base font-semibold text-text">{{ $hasSearch ? 'Sin resultados' : 'Todavía no hay roles' }}</h3>
            <p class="mx-auto mt-2 max-w-md text-sm leading-relaxed text-text/60">
                {{ $hasSearch ? 'No se encontraron roles con ese nombre.' : 'Crea un rol y selecciona los permisos que podrá usar.' }}
            </p>
        </x-card>
    @else
        <div class="grid gap-5 xl:grid-cols-2">
            @foreach ($roles as $role)
                <x-card wire:key="role-card-{{ $role->id }}" padding="p-5 sm:p-6">
                    <div class="flex items-start justify-between gap-4">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="truncate text-lg font-semibold text-text">{{ $role->label }}</h3>
                                <x-badge variant="neutral">{{ $role->users_count }} {{ $role->users_count === 1 ? 'usuario' : 'usuarios' }}</x-badge>
                            </div>
                            <p class="mt-1 font-mono text-xs text-text/50">{{ $role->name }}</p>
                        </div>

                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-primary/10 text-primary" aria-hidden="true">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 15.75a6.75 6.75 0 1 0 0-13.5 6.75 6.75 0 0 0 0 13.5Z" />
                                <path d="M3.75 21.75a8.25 8.25 0 0 1 16.5 0" />
                            </svg>
                        </span>
                    </div>

                    <div class="mt-5 rounded-2xl bg-background/65 p-4">
                        <p class="text-xs font-semibold uppercase tracking-wide text-text/50">
                            {{ $role->permissions_count }} {{ $role->permissions_count === 1 ? 'permiso activo' : 'permisos activos' }}
                        </p>

                        @if ($role->permissions->isEmpty())
                            <p class="mt-2 text-sm text-text/55">Este rol no tiene permisos activos.</p>
                        @else
                            <div class="mt-3 flex flex-wrap gap-2">
                                @foreach ($role->permissions->take(5) as $permission)
                                    <x-badge variant="accent">{{ $permission->label }}</x-badge>
                                @endforeach
                                @if ($role->permissions_count > 5)
                                    <x-badge variant="neutral">+{{ $role->permissions_count - 5 }} más</x-badge>
                                @endif
                            </div>
                        @endif
                    </div>

                    <div class="mt-5 flex flex-wrap items-center justify-end gap-2 border-t border-border pt-4">
                        @can('update', $role)
                            <x-button variant="secondary" wire:click="openEditModal({{ $role->id }})">
                                Editar permisos
                            </x-button>
                        @endcan

                        @can('delete', $role)
                            <button
                                type="button"
                                wire:click="confirmDelete({{ $role->id }})"
                                class="inline-flex items-center rounded-full px-4 py-2 text-sm font-semibold text-danger transition hover:bg-danger/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-danger/30"
                            >
                                Eliminar
                            </button>
                        @endcan
                    </div>
                </x-card>
            @endforeach
        </div>

        {{ $roles->links() }}
    @endif

    <x-modal
        name="role-form"
        :title="$editingRoleId !== null ? 'Editar rol' : 'Nuevo rol'"
        max-width="3xl"
    >
        <form id="role-form" wire:submit="save" class="space-y-6" novalidate>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-input
                    name="label"
                    label="Nombre del rol"
                    placeholder="Ej. Supervisor"
                    wire:model.live.debounce.300ms="label"
                    required
                />

                <x-input
                    name="name"
                    label="Identificador"
                    hint="Solo letras minúsculas, números y guiones."
                    wire:model="name"
                    :disabled="$editingRoleId !== null"
                    required
                />
            </div>

            <div>
                <div class="mb-4">
                    <h3 class="text-sm font-semibold text-text">Permisos del rol</h3>
                    <p class="mt-1 text-xs leading-relaxed text-text/55">
                        Activa únicamente las acciones que este rol necesita. Los cambios se aplican a todos los usuarios que tengan el rol.
                    </p>
                </div>

                <div class="grid gap-4 lg:grid-cols-2">
                    @foreach ($permissionGroups as $group)
                        <section class="rounded-2xl border border-border bg-background/40 p-4">
                            <h4 class="text-sm font-semibold text-text">{{ $group['label'] }}</h4>
                            <div class="mt-3 space-y-3">
                                @foreach ($group['permissions'] as $permissionName => $permissionLabel)
                                    <label class="flex cursor-pointer items-start gap-3 rounded-xl p-2 transition hover:bg-surface">
                                        <input
                                            type="checkbox"
                                            value="{{ $permissionName }}"
                                            wire:model="permissionNames"
                                            class="mt-0.5 h-4 w-4 shrink-0 rounded border-border accent-primary focus:ring-2 focus:ring-primary/30"
                                        >
                                        <span class="text-sm leading-snug text-text/75">{{ $permissionLabel }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </section>
                    @endforeach
                </div>

                @error('permissionNames')
                    <p class="mt-2 text-sm text-danger">{{ $message }}</p>
                @enderror
                @error('permissionNames.*')
                    <p class="mt-2 text-sm text-danger">{{ $message }}</p>
                @enderror
            </div>
        </form>

        <x-slot:footer>
            <x-button variant="secondary" wire:click="closeForm">Cancelar</x-button>
            <x-button type="submit" form="role-form" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">{{ $editingRoleId !== null ? 'Guardar cambios' : 'Crear rol' }}</span>
                <span wire:loading wire:target="save">Guardando...</span>
            </x-button>
        </x-slot:footer>
    </x-modal>

    <x-modal name="delete-role-modal" title="Eliminar rol" max-width="md">
        <div class="space-y-4">
            <p class="text-sm leading-relaxed text-text/75">
                ¿Seguro que deseas eliminar el rol <strong class="font-semibold text-text">{{ $deleteTargetLabel }}</strong>?
            </p>
            <x-alert variant="warning" title="Acción irreversible">
                Los permisos configurados para este rol se eliminarán permanentemente.
            </x-alert>
        </div>

        <x-slot:footer>
            <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'delete-role-modal')">
                Cancelar
            </x-button>
            <x-button variant="danger" wire:click="deleteRole" wire:loading.attr="disabled" wire:target="deleteRole">
                <span wire:loading.remove wire:target="deleteRole">Eliminar rol</span>
                <span wire:loading wire:target="deleteRole">Eliminando...</span>
            </x-button>
        </x-slot:footer>
    </x-modal>
</div>
