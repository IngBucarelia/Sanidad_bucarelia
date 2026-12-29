<div
    x-data="{}"
    x-on:open-user-form.window="$dispatch('open-modal', 'user-form')"
    x-on:close-user-form.window="$dispatch('close-modal', 'user-form')"
    x-on:open-status-modal.window="$dispatch('open-modal', 'status-modal')"
    x-on:close-status-modal.window="$dispatch('close-modal', 'status-modal')"
    x-on:open-delete-modal.window="$dispatch('open-modal', 'delete-modal')"
    x-on:close-delete-modal.window="$dispatch('close-modal', 'delete-modal')"
    class="space-y-6"
>
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="max-w-2xl">
            <p class="text-sm font-semibold uppercase tracking-[0.18em] text-primary">Administración</p>
            <h2 class="mt-1 text-2xl font-bold tracking-tight text-text sm:text-3xl">Gestión de usuarios</h2>
            <p class="mt-2 text-sm leading-relaxed text-text/65">
                Administra las cuentas, su estado de acceso y la información de contacto del equipo.
            </p>
        </div>

        @can('create', \App\Models\User::class)
            <x-button
                wire:click="openCreateModal"
                wire:loading.attr="disabled"
                wire:target="openCreateModal"
                class="self-start sm:self-auto"
            >
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                </svg>
                <span wire:loading.remove wire:target="openCreateModal">Nuevo usuario</span>
                <span wire:loading wire:target="openCreateModal">Abriendo...</span>
            </x-button>
        @endcan
    </div>

    @if ($feedbackMessage !== '')
        <x-alert
            wire:key="users-feedback-{{ $feedbackKey }}"
            :variant="$feedbackType === 'error' ? 'danger' : 'success'"
            :title="$feedbackType === 'error' ? 'No se pudo completar la acción' : 'Operación exitosa'"
            dismissible
        >
            {{ $feedbackMessage }}
        </x-alert>
    @endif

    <x-card padding="p-4 sm:p-5">
        <div class="mb-4 flex flex-wrap items-start justify-between gap-2">
            <div>
                <h3 class="text-sm font-semibold text-text">Filtros de búsqueda</h3>
                <p class="mt-0.5 text-xs text-text/55">Encuentra usuarios por nombre, correo o documento.</p>
            </div>

            @if ($hasFilters || $hasSort)
                <button
                    type="button"
                    wire:click="clearFilters"
                    class="rounded-full px-3 py-1.5 text-xs font-semibold text-primary transition hover:bg-primary/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
                >
                    Limpiar filtros
                </button>
            @endif
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-input
                name="search"
                label="Buscar"
                placeholder="Nombre, correo o documento"
                wire:model.live.debounce.300ms="search"
                autocomplete="off"
            />

            <x-select
                name="status"
                label="Estado"
                :options="[
                    'all' => 'Todos los estados',
                    'active' => 'Activos',
                    'inactive' => 'Inactivos',
                    'trashed' => 'Eliminados',
                ]"
                :selected="$status"
                wire:model.live="status"
            />

            <x-select
                name="sort"
                label="Ordenar por"
                :options="[
                    'name' => 'Nombre',
                    'email' => 'Correo electrónico',
                    'document' => 'Documento',
                    'is_active' => 'Estado',
                ]"
                :selected="$sort"
                wire:model.live="sort"
            />

            <div>
                <span class="mb-1.5 block text-sm font-medium text-text">Dirección</span>
                <x-button
                    variant="secondary"
                    class="w-full"
                    wire:click="toggleDirection"
                    wire:loading.attr="disabled"
                    wire:target="toggleDirection"
                    aria-label="Cambiar dirección del orden"
                >
                    @if ($direction === 'asc')
                        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M10 17a.75.75 0 0 1-.75-.75V5.612L5.29 9.77a.75.75 0 0 1-1.08-1.04l5.25-5.5a.75.75 0 0 1 1.08 0l5.25 5.5a.75.75 0 1 1-1.08 1.04l-3.96-4.158V16.25A.75.75 0 0 1 10 17Z" clip-rule="evenodd" />
                        </svg>
                    @else
                        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M10 3a.75.75 0 0 1 .75.75v10.638l3.96-4.158a.75.75 0 1 1 1.08 1.04l-5.25 5.5a.75.75 0 0 1-1.08 0l-5.25-5.5a.75.75 0 1 1 1.08-1.04l3.96 4.158V3.75A.75.75 0 0 1 10 3Z" clip-rule="evenodd" />
                        </svg>
                    @endif
                    <span>{{ $direction === 'asc' ? 'Ascendente' : 'Descendente' }}</span>
                </x-button>
            </div>
        </div>
    </x-card>

    <x-card padding="p-0">
        @if ($users->isEmpty())
            <div class="px-6 py-14 text-center sm:px-8">
                <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-background text-primary" aria-hidden="true">
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                    </svg>
                </span>

                @if ($status === 'trashed' && ! $hasSearch)
                    <h3 class="mt-4 text-base font-semibold text-text">No hay usuarios eliminados</h3>
                    <p class="mx-auto mt-2 max-w-md text-sm leading-relaxed text-text/60">
                        Los usuarios que elimines aparecerán aquí para que puedas restaurarlos cuando lo necesites.
                    </p>
                    <div class="mt-5 flex justify-center">
                        <x-button variant="secondary" wire:click="clearFilters">Ver todos los usuarios</x-button>
                    </div>
                @elseif ($hasFilters)
                    <h3 class="mt-4 text-base font-semibold text-text">Sin resultados</h3>
                    <p class="mx-auto mt-2 max-w-md text-sm leading-relaxed text-text/60">
                        No se encontraron usuarios que coincidan con la búsqueda o los filtros seleccionados. Prueba con otro término o cambia el estado del filtro.
                    </p>
                    <div class="mt-5 flex justify-center">
                        <x-button variant="secondary" wire:click="clearFilters">Limpiar filtros</x-button>
                    </div>
                @else
                    <h3 class="mt-4 text-base font-semibold text-text">Todavía no hay usuarios</h3>
                    <p class="mx-auto mt-2 max-w-md text-sm leading-relaxed text-text/60">
                        Crea el primer usuario para comenzar a gestionar el acceso al panel.
                    </p>
                    @can('create', \App\Models\User::class)
                        <div class="mt-5 flex justify-center">
                            <x-button wire:click="openCreateModal">Crear usuario</x-button>
                        </div>
                    @endcan
                @endif
            </div>
        @else
            <div class="hidden overflow-x-auto md:block">
                <table class="min-w-full divide-y divide-border text-left text-sm">
                    <thead class="bg-background/60">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-text/60">Usuario</th>
                            <th scope="col" class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-text/60">Documento</th>
                            <th scope="col" class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-text/60">Rol</th>
                            <th scope="col" class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-text/60">Teléfono</th>
                            <th scope="col" class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-text/60">Estado</th>
                            <th scope="col" class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-text/60">Última sincronización</th>
                            <th scope="col" class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wide text-text/60">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border bg-surface">
                        @foreach ($users as $user)
                            @php
                                $isSelf = (int) auth()->id() === (int) $user->id;
                                $initial = mb_strtoupper(mb_substr(trim($user->name), 0, 1));
                            @endphp

                            <tr wire:key="user-row-{{ $user->id }}" class="transition hover:bg-background/40">
                                <td class="px-6 py-4">
                                    <div class="flex items-center gap-3">
                                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-sm font-bold {{ $user->trashed() ? 'bg-danger/10 text-danger' : 'bg-background text-primary' }}" aria-hidden="true">
                                            {{ $initial }}
                                        </span>

                                        <div class="min-w-0">
                                            <p class="flex flex-wrap items-center gap-2 font-semibold text-text">
                                                <span class="truncate">{{ $user->name }}</span>
                                                @if ($isSelf)
                                                    <x-badge variant="neutral">Tú</x-badge>
                                                @endif
                                            </p>
                                            <p class="mt-0.5 truncate text-xs text-text/60">{{ $user->email }}</p>
                                        </div>
                                    </div>
                                </td>

                                <td class="whitespace-nowrap px-6 py-4 text-text/75">{{ $user->document ?: '—' }}</td>
                                <td class="px-6 py-4">
                                    @if ($user->isAdmin())
                                        <x-badge variant="primary">Administrador</x-badge>
                                    @elseif ($user->roles->isNotEmpty())
                                        <div class="flex flex-wrap gap-1.5">
                                            @foreach ($user->roles as $role)
                                                <x-badge variant="neutral">{{ $role->label }}</x-badge>
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="text-text/45">Sin rol</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-text/75">{{ $user->phone ?: '—' }}</td>

                                <td class="whitespace-nowrap px-6 py-4">
                                    @if ($user->trashed())
                                        <x-badge variant="danger">Eliminado</x-badge>
                                        @if ($user->deleted_at)
                                            <p class="mt-1 text-xs text-text/50">{{ $user->deleted_at->locale('es')->translatedFormat('d M Y') }}</p>
                                        @endif
                                    @elseif ($user->is_active)
                                        <x-badge variant="accent">Activo</x-badge>
                                    @else
                                        <x-badge variant="neutral">Inactivo</x-badge>
                                    @endif
                                </td>

                                <td class="whitespace-nowrap px-6 py-4 text-text/75">
                                    @if ($user->last_synced_at)
                                        <span class="font-medium text-text">{{ $user->last_synced_at->locale('es')->translatedFormat('d M Y, H:i') }}</span>
                                    @else
                                        <span class="text-text/45">Nunca</span>
                                    @endif
                                </td>

                                <td class="whitespace-nowrap px-6 py-4 text-right">
                                    @include('livewire.users.partials.actions', ['user' => $user])
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <ul class="divide-y divide-border md:hidden">
                @foreach ($users as $user)
                    @php
                        $isSelf = (int) auth()->id() === (int) $user->id;
                        $initial = mb_strtoupper(mb_substr(trim($user->name), 0, 1));
                    @endphp

                    <li wire:key="user-card-{{ $user->id }}" class="space-y-4 p-4 sm:p-5">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex min-w-0 items-center gap-3">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-sm font-bold {{ $user->trashed() ? 'bg-danger/10 text-danger' : 'bg-background text-primary' }}" aria-hidden="true">
                                    {{ $initial }}
                                </span>

                                <div class="min-w-0">
                                    <p class="flex flex-wrap items-center gap-2 font-semibold text-text">
                                        <span class="truncate">{{ $user->name }}</span>
                                        @if ($isSelf)
                                            <x-badge variant="neutral">Tú</x-badge>
                                        @endif
                                    </p>
                                    <p class="mt-0.5 truncate text-sm text-text/60">{{ $user->email }}</p>
                                </div>
                            </div>

                            <div class="shrink-0">
                                @if ($user->trashed())
                                    <x-badge variant="danger">Eliminado</x-badge>
                                @elseif ($user->is_active)
                                    <x-badge variant="accent">Activo</x-badge>
                                @else
                                    <x-badge variant="neutral">Inactivo</x-badge>
                                @endif
                            </div>
                        </div>

                        <dl class="grid grid-cols-2 gap-3 rounded-2xl bg-background/60 p-3 text-sm">
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-text/50">Documento</dt>
                                <dd class="mt-1 break-words font-medium text-text/80">{{ $user->document ?: '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-text/50">Teléfono</dt>
                                <dd class="mt-1 break-words font-medium text-text/80">{{ $user->phone ?: '—' }}</dd>
                            </div>
                            <div class="col-span-2">
                                <dt class="text-xs font-medium uppercase tracking-wide text-text/50">Rol</dt>
                                <dd class="mt-1 font-medium text-text/80">
                                    @if ($user->isAdmin())
                                        Administrador
                                    @elseif ($user->roles->isNotEmpty())
                                        {{ $user->roles->pluck('label')->implode(', ') }}
                                    @else
                                        Sin rol
                                    @endif
                                </dd>
                            </div>
                            <div class="col-span-2">
                                <dt class="text-xs font-medium uppercase tracking-wide text-text/50">Última sincronización</dt>
                                <dd class="mt-1 font-medium text-text/80">
                                    {{ $user->last_synced_at ? $user->last_synced_at->locale('es')->translatedFormat('d M Y, H:i') : 'Nunca' }}
                                </dd>
                            </div>
                        </dl>

                        @include('livewire.users.partials.actions', ['user' => $user])
                    </li>
                @endforeach
            </ul>

            {{ $users->links('livewire.users.partials.pagination') }}
        @endif
    </x-card>

    <x-modal
        name="user-form"
        :title="$editingUserId !== null ? 'Editar usuario' : 'Nuevo usuario'"
        max-width="2xl"
    >
        <form id="user-form" wire:submit="save" class="space-y-6" novalidate>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-input
                    name="name"
                    label="Nombre completo"
                    placeholder="Ej. Ana Pérez"
                    wire:model="name"
                    autocomplete="name"
                    required
                />

                <x-input
                    name="email"
                    type="email"
                    label="Correo electrónico"
                    placeholder="nombre@ejemplo.com"
                    wire:model="email"
                    autocomplete="email"
                    required
                />

                <x-input
                    name="document"
                    label="Documento"
                    placeholder="Ej. 1020304050"
                    hint="Opcional. Debe ser único si se registra."
                    wire:model="document"
                    autocomplete="off"
                />

                <x-input
                    name="phone"
                    type="tel"
                    label="Teléfono"
                    placeholder="Ej. +57 300 123 4567"
                    wire:model="phone"
                    autocomplete="tel"
                />

                <div class="sm:col-span-2">
                    <x-select
                        name="role"
                        label="Rol de acceso"
                        placeholder="Sin rol"
                        :options="$roleOptions"
                        :selected="$role"
                        wire:model="role"
                        :disabled="! $canAssignRoles"
                        hint="{{ $canAssignRoles ? 'Los permisos del rol determinan el acceso del usuario.' : 'Tu rol no tiene permiso para asignar o cambiar roles.' }}"
                    />
                </div>

                <div class="sm:col-span-2">
                    <x-input
                        name="password"
                        type="password"
                        label="Contraseña"
                        :hint="$editingUserId !== null ? 'Déjala vacía para conservar la contraseña actual. Si la cambias, debe tener al menos 8 caracteres.' : 'Debe tener al menos 8 caracteres.'"
                        wire:model="password"
                        autocomplete="new-password"
                        :required="$editingUserId === null"
                    />
                </div>
            </div>

            <div>
                <label for="is_active" class="flex w-fit items-start gap-3 {{ ($editingSelf || ($editingUserId !== null && ! $canToggleEditedUser)) ? 'cursor-not-allowed' : 'cursor-pointer' }}">
                    <input
                        id="is_active"
                        type="checkbox"
                        wire:model="is_active"
                        @disabled($editingSelf || ($editingUserId !== null && ! $canToggleEditedUser))
                        class="mt-0.5 h-4 w-4 rounded border-border accent-primary focus:ring-2 focus:ring-primary/30 disabled:cursor-not-allowed disabled:opacity-60"
                    >
                    <span>
                        <span class="block text-sm font-medium text-text">Cuenta activa</span>
                        <span class="mt-0.5 block text-xs leading-relaxed text-text/60">
                            @if ($editingSelf)
                                No puedes desactivar tu propia cuenta.
                            @elseif ($editingUserId !== null && ! $canToggleEditedUser)
                                Tu rol no tiene permiso para activar o desactivar este usuario.
                            @else
                                Los usuarios inactivos no pueden iniciar sesión.
                            @endif
                        </span>
                    </span>
                </label>

                @error('is_active')
                    <p class="mt-1.5 text-sm text-danger">{{ $message }}</p>
                @enderror
            </div>
        </form>

        <x-slot:footer>
            <x-button
                variant="secondary"
                wire:click="closeForm"
                wire:loading.attr="disabled"
                wire:target="closeForm"
            >
                Cancelar
            </x-button>
            <x-button type="submit" form="user-form" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">{{ $editingUserId !== null ? 'Guardar cambios' : 'Crear usuario' }}</span>
                <span wire:loading wire:target="save">Guardando...</span>
            </x-button>
        </x-slot:footer>
    </x-modal>

    <x-modal
        name="status-modal"
        :title="$statusTargetActive ? 'Desactivar usuario' : 'Activar usuario'"
        max-width="md"
    >
        <div class="space-y-4">
            <p class="text-sm leading-relaxed text-text/75">
                ¿Seguro que deseas
                <strong class="font-semibold text-text">{{ $statusTargetActive ? 'desactivar' : 'activar' }}</strong>
                a <strong class="font-semibold text-text">{{ $statusTargetName }}</strong>?
            </p>

            <x-alert :variant="$statusTargetActive ? 'warning' : 'info'">
                @if ($statusTargetActive)
                    El usuario no podrá iniciar sesión y sus sesiones activas serán cerradas.
                @else
                    El usuario podrá iniciar sesión nuevamente con sus credenciales.
                @endif
            </x-alert>
        </div>

        <x-slot:footer>
            <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'status-modal')">
                Cancelar
            </x-button>
            <x-button
                :variant="$statusTargetActive ? 'warning' : 'primary'"
                wire:click="toggleStatus"
                wire:loading.attr="disabled"
                wire:target="toggleStatus"
            >
                <span wire:loading.remove wire:target="toggleStatus">{{ $statusTargetActive ? 'Desactivar' : 'Activar' }}</span>
                <span wire:loading wire:target="toggleStatus">Procesando...</span>
            </x-button>
        </x-slot:footer>
    </x-modal>

    <x-modal name="delete-modal" title="Eliminar usuario" max-width="md">
        <div class="space-y-4">
            <p class="text-sm leading-relaxed text-text/75">
                ¿Seguro que deseas eliminar a <strong class="font-semibold text-text">{{ $deleteTargetName }}</strong>?
            </p>

            <x-alert variant="warning" title="Eliminación reversible">
                El usuario se moverá a la papelera y no podrá iniciar sesión. Podrás restaurarlo desde el filtro «Eliminados».
            </x-alert>
        </div>

        <x-slot:footer>
            <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'delete-modal')">
                Cancelar
            </x-button>
            <x-button
                variant="danger"
                wire:click="deleteUser"
                wire:loading.attr="disabled"
                wire:target="deleteUser"
            >
                <span wire:loading.remove wire:target="deleteUser">Eliminar usuario</span>
                <span wire:loading wire:target="deleteUser">Eliminando...</span>
            </x-button>
        </x-slot:footer>
    </x-modal>
</div>
