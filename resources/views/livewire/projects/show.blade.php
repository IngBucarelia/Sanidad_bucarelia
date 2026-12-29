@php
    $statusVariant = match ($project->status) {
        \App\Models\Project::STATUS_ACTIVE => 'accent',
        \App\Models\Project::STATUS_ARCHIVED => 'neutral',
        default => 'warning',
    };
    $statusLabel = \App\Models\Project::STATUS_OPTIONS[$project->status] ?? ucfirst((string) $project->status);
@endphp

<div class="space-y-6">
    <div class="flex flex-col gap-5 lg:flex-row lg:items-start lg:justify-between">
        <div class="min-w-0">
            <a
                href="{{ route('projects.index') }}"
                wire:navigate
                class="inline-flex items-center gap-2 rounded-full text-sm font-semibold text-primary transition hover:text-primary-light focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
            >
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M17 10a.75.75 0 0 1-.75.75H5.612l4.158 3.96a.75.75 0 1 1-1.04 1.08l-5.5-5.25a.75.75 0 0 1 0-1.08l5.5-5.25a.75.75 0 1 1 1.04 1.08L5.612 9.25H16.25A.75.75 0 0 1 17 10Z" clip-rule="evenodd" />
                </svg>
                Volver a proyectos
            </a>

            <div class="mt-4 flex items-start gap-4">
                <span
                    class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl text-white shadow-soft-sm"
                    style="background-color: {{ $project->colorHex() }}"
                    aria-hidden="true"
                >
                    <x-project-icon :name="$project->icon" class="h-7 w-7" />
                </span>

                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-2xl font-bold tracking-tight text-text sm:text-3xl">{{ $project->name }}</h2>
                        <x-badge :variant="$statusVariant">{{ $statusLabel }}</x-badge>
                    </div>
                    <p class="mt-2 max-w-3xl text-sm leading-relaxed text-text/65">
                        {{ $project->description ?: 'Este proyecto aún no tiene descripción.' }}
                    </p>
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 lg:justify-end">
            @can('update', $project)
                <x-button
                    href="{{ route('projects.edit', $project) }}"
                    wire:navigate
                    variant="secondary"
                    size="sm"
                >
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path d="m5.433 13.917 1.262-3.155A4 4 0 0 1 7.58 9.42l6.92-6.918a2.121 2.121 0 0 1 3 3l-6.92 6.918c-.383.383-.84.685-1.343.886l-3.154 1.262a.5.5 0 0 1-.65-.65Z" />
                        <path d="M3.5 5.75c0-.69.56-1.25 1.25-1.25H10A.75.75 0 0 0 10 3H4.75A2.75 2.75 0 0 0 2 5.75v9.5A2.75 2.75 0 0 0 4.75 18h9.5A2.75 2.75 0 0 0 17 15.25V10a.75.75 0 0 0-1.5 0v5.25c0 .69-.56 1.25-1.25 1.25h-9.5c-.69 0-1.25-.56-1.25-1.25v-9.5Z" />
                    </svg>
                    Editar
                </x-button>
            @endcan

            @can('create', \App\Models\Project::class)
                <x-button
                    variant="secondary"
                    size="sm"
                    wire:click="duplicateProject"
                    wire:loading.attr="disabled"
                    wire:target="duplicateProject"
                >
                    <span wire:loading.remove wire:target="duplicateProject">Duplicar</span>
                    <span wire:loading wire:target="duplicateProject">Duplicando...</span>
                </x-button>
            @endcan

            @can('archive', $project)
                @if ($project->isArchived())
                    <x-button
                        variant="primary"
                        size="sm"
                        wire:click="restoreArchivedProject"
                        wire:confirm="¿Restaurar este proyecto archivado?"
                        wire:loading.attr="disabled"
                        wire:target="restoreArchivedProject"
                    >
                        Restaurar
                    </x-button>
                @else
                    <x-button
                        variant="warning"
                        size="sm"
                        wire:click="archiveProject"
                        wire:confirm="¿Archivar este proyecto? Podrás restaurarlo después."
                        wire:loading.attr="disabled"
                        wire:target="archiveProject"
                    >
                        Archivar
                    </x-button>
                @endif
            @endcan

            @can('delete', $project)
                <x-button
                    variant="danger"
                    size="sm"
                    wire:click="deleteProject"
                    wire:confirm="¿Eliminar este proyecto? Podrás restaurarlo desde el filtro Eliminados."
                    wire:loading.attr="disabled"
                    wire:target="deleteProject"
                >
                    Eliminar
                </x-button>
            @endcan
        </div>
    </div>

    @if (session('success'))
        <x-alert variant="success" title="Operación exitosa" dismissible>
            {{ session('success') }}
        </x-alert>
    @endif

    @if (session('error'))
        <x-alert variant="danger" title="No se pudo completar la acción" dismissible>
            {{ session('error') }}
        </x-alert>
    @endif

    @if ($feedbackMessage !== '')
        <x-alert
            wire:key="project-feedback-{{ $feedbackKey }}"
            :variant="$feedbackType === 'error' ? 'danger' : 'success'"
            :title="$feedbackType === 'error' ? 'No se pudo completar la acción' : 'Operación exitosa'"
            dismissible
        >
            {{ $feedbackMessage }}
        </x-alert>
    @endif

    @if ($project->isArchived())
        <x-alert variant="warning" title="Proyecto archivado">
            @can('archive', $project)
                Este proyecto está archivado. Puedes restaurarlo para devolverlo al estado activo.
            @else
                Este proyecto está archivado. Solo un coordinador puede restaurarlo.
            @endcan
        </x-alert>
    @endif

    <x-card padding="p-0">
        <div class="border-b border-border px-4 sm:px-6">
            <div class="flex gap-1 overflow-x-auto" role="tablist" aria-label="Secciones del proyecto">
                <button
                    type="button"
                    role="tab"
                    id="project-tab-summary"
                    aria-controls="project-panel-summary"
                    aria-selected="{{ $tab === 'summary' ? 'true' : 'false' }}"
                    wire:click="setTab('summary')"
                    class="whitespace-nowrap border-b-2 px-4 py-4 text-sm font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary/30 {{ $tab === 'summary' ? 'border-primary text-primary' : 'border-transparent text-text/60 hover:text-text' }}"
                >
                    Resumen
                </button>
                <button
                    type="button"
                    role="tab"
                    id="project-tab-team"
                    aria-controls="project-panel-team"
                    aria-selected="{{ $tab === 'team' ? 'true' : 'false' }}"
                    wire:click="setTab('team')"
                    class="whitespace-nowrap border-b-2 px-4 py-4 text-sm font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary/30 {{ $tab === 'team' ? 'border-primary text-primary' : 'border-transparent text-text/60 hover:text-text' }}"
                >
                    Equipo
                    <span class="ml-1.5 rounded-full bg-background px-2 py-0.5 text-[11px] font-semibold text-text/65">
                        {{ $project->members_count }}
                    </span>
                </button>
                <button
                    type="button"
                    role="tab"
                    id="project-tab-forms"
                    aria-controls="project-panel-forms"
                    aria-selected="{{ $tab === 'forms' ? 'true' : 'false' }}"
                    wire:click="setTab('forms')"
                    class="whitespace-nowrap border-b-2 px-4 py-4 text-sm font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary/30 {{ $tab === 'forms' ? 'border-primary text-primary' : 'border-transparent text-text/60 hover:text-text' }}"
                >
                    Formulario
                </button>
                @if ($canManageDevices)
                    <button
                        type="button"
                        role="tab"
                        id="project-tab-devices"
                        aria-controls="project-panel-devices"
                        aria-selected="{{ $tab === 'devices' ? 'true' : 'false' }}"
                        wire:click="setTab('devices')"
                        class="whitespace-nowrap border-b-2 px-4 py-4 text-sm font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary/30 {{ $tab === 'devices' ? 'border-primary text-primary' : 'border-transparent text-text/60 hover:text-text' }}"
                    >
                        Celulares
                    </button>
                @endif
                @if ($canManageWorkers)
                    <button
                        type="button"
                        role="tab"
                        id="project-tab-workers"
                        aria-controls="project-panel-workers"
                        aria-selected="{{ $tab === 'workers' ? 'true' : 'false' }}"
                        wire:click="setTab('workers')"
                        class="whitespace-nowrap border-b-2 px-4 py-4 text-sm font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary/30 {{ $tab === 'workers' ? 'border-primary text-primary' : 'border-transparent text-text/60 hover:text-text' }}"
                    >
                        Trabajadores
                    </button>
                @endif
                @if ($canViewRecords)
                    <button
                        type="button"
                        role="tab"
                        id="project-tab-data"
                        aria-controls="project-panel-data"
                        aria-selected="{{ $tab === 'data' ? 'true' : 'false' }}"
                        wire:click="setTab('data')"
                        class="whitespace-nowrap border-b-2 px-4 py-4 text-sm font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary/30 {{ $tab === 'data' ? 'border-primary text-primary' : 'border-transparent text-text/60 hover:text-text' }}"
                    >
                        Datos
                        <span class="ml-1.5 rounded-full bg-background px-2 py-0.5 text-[11px] font-semibold text-text/65">
                            {{ $recordsCount }}
                        </span>
                    </button>
                @endif
            </div>
        </div>

        <div class="p-6 sm:p-8">
            @if ($tab === 'summary')
                <div
                    id="project-panel-summary"
                    role="tabpanel"
                    aria-labelledby="project-tab-summary"
                    class="space-y-6"
                >
                    <div>
                        <h3 class="text-base font-semibold text-text">Descripción</h3>
                        <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-text/70">
                            {{ $project->description ?: 'Este proyecto aún no tiene descripción.' }}
                        </p>
                    </div>

                    <dl class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        <div class="rounded-2xl border border-border bg-background/40 p-4">
                            <dt class="text-xs font-medium uppercase tracking-wide text-text/50">Estado</dt>
                            <dd class="mt-2">
                                <x-badge :variant="$statusVariant">{{ $statusLabel }}</x-badge>
                            </dd>
                        </div>

                        <div class="rounded-2xl border border-border bg-background/40 p-4">
                            <dt class="text-xs font-medium uppercase tracking-wide text-text/50">Creado por</dt>
                            <dd class="mt-2 text-sm font-semibold text-text">
                                {{ $project->creator?->name ?? 'Usuario no disponible' }}
                            </dd>
                            @if ($project->creator?->email)
                                <dd class="mt-0.5 truncate text-xs text-text/55">{{ $project->creator->email }}</dd>
                            @endif
                        </div>

                        <div class="rounded-2xl border border-border bg-background/40 p-4">
                            <dt class="text-xs font-medium uppercase tracking-wide text-text/50">Miembros</dt>
                            <dd class="mt-2 text-sm font-semibold text-text">{{ $project->members_count }}</dd>
                            <dd class="mt-0.5 text-xs text-text/55">Integrantes asignados al proyecto.</dd>
                        </div>

                        <div class="rounded-2xl border border-border bg-background/40 p-4">
                            <dt class="text-xs font-medium uppercase tracking-wide text-text/50">Fecha de inicio</dt>
                            <dd class="mt-2 text-sm font-semibold text-text">
                                {{ $project->start_date?->locale('es')->translatedFormat('d \d\e F \d\e Y') ?? 'Sin definir' }}
                            </dd>
                        </div>

                        <div class="rounded-2xl border border-border bg-background/40 p-4">
                            <dt class="text-xs font-medium uppercase tracking-wide text-text/50">Fecha de fin</dt>
                            <dd class="mt-2 text-sm font-semibold text-text">
                                {{ $project->end_date?->locale('es')->translatedFormat('d \d\e F \d\e Y') ?? 'Sin definir' }}
                            </dd>
                        </div>

                        <div class="rounded-2xl border border-border bg-background/40 p-4">
                            <dt class="text-xs font-medium uppercase tracking-wide text-text/50">Última actualización</dt>
                            <dd class="mt-2 text-sm font-semibold text-text">
                                {{ $project->updated_at?->locale('es')->translatedFormat('d \d\e F \d\e Y, H:i') ?? 'Sin definir' }}
                            </dd>
                        </div>

                        <div class="rounded-2xl border border-border bg-background/40 p-4 sm:col-span-2 xl:col-span-3">
                            <dt class="text-xs font-medium uppercase tracking-wide text-text/50">Identificador único</dt>
                            <dd class="mt-2 break-all font-mono text-xs text-text/70">{{ $project->uuid }}</dd>
                        </div>
                    </dl>
                </div>
            @elseif ($tab === 'team')
                <div
                    id="project-panel-team"
                    role="tabpanel"
                    aria-labelledby="project-tab-team"
                    class="space-y-6"
                >
                    <div>
                        <h3 class="text-base font-semibold text-text">Equipo del proyecto</h3>
                        <p class="mt-1 text-sm text-text/60">
                            Los coordinadores pueden editar el proyecto y gestionar el equipo. Los recolectores solo consultan la información.
                        </p>
                    </div>

                    @if ($members->isEmpty())
                        <div class="rounded-2xl border border-dashed border-border bg-background/40 px-6 py-10 text-center">
                            <h4 class="text-sm font-semibold text-text">Este proyecto aún no tiene integrantes</h4>
                            <p class="mx-auto mt-1 max-w-md text-sm text-text/60">Agrega integrantes para asignar responsabilidades dentro del proyecto.</p>
                        </div>
                    @else
                        <ul class="divide-y divide-border overflow-hidden rounded-2xl border border-border">
                            @foreach ($members as $member)
                                @php
                                    $memberRole = (string) ($member->pivot->role ?? \App\Models\Project::ROLE_COLLECTOR);
                                    $isLastCoordinator = $memberRole === \App\Models\Project::ROLE_COORDINATOR && $coordinatorCount <= 1;
                                    $memberInitial = mb_strtoupper(mb_substr(trim($member->name), 0, 1));
                                    $isSelf = (int) auth()->id() === (int) $member->id;
                                @endphp

                                <li
                                    wire:key="project-member-{{ $member->id }}"
                                    class="flex flex-col gap-3 bg-surface p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5"
                                >
                                    <div class="flex min-w-0 items-center gap-3">
                                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-background text-sm font-bold text-primary" aria-hidden="true">
                                            {{ $memberInitial }}
                                        </span>
                                        <div class="min-w-0">
                                            <p class="flex flex-wrap items-center gap-2 text-sm font-semibold text-text">
                                                <span class="truncate">{{ $member->name }}</span>
                                                @if ($isSelf)
                                                    <x-badge variant="neutral">Tú</x-badge>
                                                @endif
                                            </p>
                                            <p class="mt-0.5 truncate text-xs text-text/55">{{ $member->email }}</p>
                                        </div>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-2 sm:justify-end">
                                        @if ($canManageTeam)
                                            <label for="member-role-{{ $member->id }}" class="sr-only">Rol de {{ $member->name }}</label>
                                            <select
                                                id="member-role-{{ $member->id }}"
                                                wire:change="changeMemberRole({{ $member->id }}, $event.target.value)"
                                                @disabled($isLastCoordinator)
                                                title="{{ $isLastCoordinator ? 'Debe existir al menos un coordinador en el proyecto.' : 'Cambiar rol en el proyecto' }}"
                                                class="block w-40 rounded-full border border-border bg-surface px-3.5 py-1.5 text-xs font-semibold text-text shadow-soft-sm transition focus:outline-none focus:ring-2 focus:ring-primary/20 disabled:cursor-not-allowed disabled:bg-background disabled:text-text/60"
                                            >
                                                @foreach (\App\Models\Project::ROLE_OPTIONS as $roleValue => $roleLabel)
                                                    <option value="{{ $roleValue }}" @selected($memberRole === $roleValue)>{{ $roleLabel }}</option>
                                                @endforeach
                                            </select>

                                            <button
                                                type="button"
                                                wire:click="removeMember({{ $member->id }})"
                                                wire:confirm="¿Quitar a este integrante del equipo del proyecto?"
                                                wire:loading.attr="disabled"
                                                wire:target="removeMember"
                                                @disabled($isLastCoordinator)
                                                class="rounded-full px-3 py-1.5 text-xs font-semibold text-danger transition hover:bg-danger/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-danger/30 disabled:cursor-not-allowed disabled:opacity-40"
                                            >
                                                Quitar
                                            </button>
                                        @else
                                            <x-badge :variant="$memberRole === \App\Models\Project::ROLE_COORDINATOR ? 'primary' : 'neutral'">
                                                {{ \App\Models\Project::ROLE_OPTIONS[$memberRole] ?? $memberRole }}
                                            </x-badge>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @if ($canManageTeam)
                        <div class="rounded-2xl border border-border bg-background/40 p-4 sm:p-5">
                            <div>
                                <h4 class="text-sm font-semibold text-text">Agregar integrante</h4>
                                <p class="mt-1 text-xs leading-relaxed text-text/55">
                                    Selecciona un usuario activo y la función que desempeñará dentro del proyecto.
                                </p>
                            </div>

                            @if ($availableUsers->isEmpty())
                                <p class="mt-4 text-sm text-text/60">
                                    No hay usuarios activos disponibles para agregar al equipo.
                                </p>
                            @else
                                <form wire:submit="addMember" class="mt-4 space-y-4" novalidate>
                                    <div class="grid gap-4 md:grid-cols-[minmax(0,1fr)_220px_auto] md:items-start">
                                        <x-select
                                            name="newMemberId"
                                            label="Usuario"
                                            placeholder="Selecciona un usuario"
                                            :options="$availableUserOptions"
                                            :selected="$newMemberId"
                                            wire:model="newMemberId"
                                        />

                                        <x-select
                                            name="newMemberRole"
                                            label="Rol en el proyecto"
                                            :options="\App\Models\Project::ROLE_OPTIONS"
                                            :selected="$newMemberRole"
                                            wire:model="newMemberRole"
                                        />

                                        <div class="md:pt-6">
                                            <x-button
                                                type="submit"
                                                class="w-full md:w-auto"
                                                wire:loading.attr="disabled"
                                                wire:target="addMember"
                                            >
                                                <span wire:loading.remove wire:target="addMember">Agregar</span>
                                                <span wire:loading wire:target="addMember">Agregando...</span>
                                            </x-button>
                                        </div>
                                    </div>
                                </form>
                            @endif
                        </div>
                    @endif
                </div>
            @elseif ($tab === 'devices' && $canManageDevices)
                <div
                    id="project-panel-devices"
                    role="tabpanel"
                    aria-labelledby="project-tab-devices"
                >
                    <livewire:projects.devices-tab
                        :project="$project"
                        :key="'project-devices-tab-'.$project->id"
                    />
                </div>
            @elseif ($tab === 'workers' && $canManageWorkers)
                <div
                    id="project-panel-workers"
                    role="tabpanel"
                    aria-labelledby="project-tab-workers"
                >
                    <livewire:projects.workers-tab
                        :project="$project"
                        :key="'project-workers-tab-'.$project->id"
                    />
                </div>
            @elseif ($tab === 'data' && $canViewRecords)
                <div
                    id="project-panel-data"
                    role="tabpanel"
                    aria-labelledby="project-tab-data"
                >
                    <livewire:projects.data-tab
                        :project="$project"
                        :key="'project-data-tab-'.$project->id"
                    />
                </div>
            @else
                <div
                    id="project-panel-forms"
                    role="tabpanel"
                    aria-labelledby="project-tab-forms"
                    class="space-y-6"
                >
                    @if ($canManageForm)
                        <livewire:projects.form-builder
                            :project="$project"
                            :key="'project-form-builder-'.$project->id"
                        />
                    @else
                        <div class="flex flex-col items-center justify-center rounded-3xl border border-dashed border-border bg-background/40 px-6 py-14 text-center">
                            <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-surface text-primary shadow-soft-sm" aria-hidden="true">
                                <x-form-icon name="clipboard" class="h-7 w-7" />
                            </span>
                            <x-badge variant="neutral" class="mt-4">Acceso restringido</x-badge>
                            <h3 class="mt-3 text-lg font-semibold text-text">Formulario del proyecto</h3>
                            <p class="mx-auto mt-2 max-w-md text-sm leading-relaxed text-text/60">
                                No tienes permiso para administrar el formulario de este proyecto. Solicita acceso a un administrador.
                            </p>
                        </div>
                    @endif
                    <section class="rounded-2xl border border-border p-4 sm:p-5" aria-labelledby="versions-title">
                        <h3 id="versions-title" class="font-semibold text-text">Historial de versiones</h3>
                        @forelse ($versions as $version)
                            <div class="border-b border-border py-3 text-sm">
                                <span class="font-semibold">Versión {{ $version->number }}</span>
                                <span class="text-text/60"> · {{ $version->created_at->format('d/m/Y H:i') }} · {{ $version->author?->name ?? 'Usuario no disponible' }}</span>
                            </div>
                        @empty
                            <p class="mt-3 text-sm text-text/60">Todavía no hay versiones publicadas.</p>
                        @endforelse
                    </section>
                </div>
            @endif
        </div>
    </x-card>
</div>
