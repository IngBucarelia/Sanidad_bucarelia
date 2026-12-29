@php
    $statusOptions = [
        'all' => 'Todos los estados',
        \App\Models\Project::STATUS_DRAFT => 'Borradores',
        \App\Models\Project::STATUS_ACTIVE => 'Activos',
        \App\Models\Project::STATUS_ARCHIVED => 'Archivados',
    ];

    if ($canViewTrashed) {
        $statusOptions['trashed'] = 'Eliminados';
    }
@endphp

<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="max-w-2xl">
            <p class="text-sm font-semibold uppercase tracking-[0.18em] text-primary">Módulos</p>
            <h2 class="mt-1 text-2xl font-bold tracking-tight text-text sm:text-3xl">Proyectos</h2>
            <p class="mt-2 text-sm leading-relaxed text-text/65">
                Organiza los proyectos de campo, su estado, sus trabajadores y su información general.
            </p>
        </div>

        @can('create', \App\Models\Project::class)
            <div class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
                <x-button
                    href="{{ route('projects.import') }}"
                    variant="secondary"
                    wire:navigate
                >
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path d="M9.25 13.25a.75.75 0 0 0 1.5 0V4.636l2.955 3.129a.75.75 0 0 0 1.09-1.03l-4.25-4.5a.75.75 0 0 0-1.09 0l-4.25 4.5a.75.75 0 1 0 1.09 1.03L9.25 4.636v8.614ZM3.5 12.75a.75.75 0 0 0-1.5 0v2.5A2.75 2.75 0 0 0 4.75 18h10.5A2.75 2.75 0 0 0 18 15.25v-2.5a.75.75 0 0 0-1.5 0v2.5c0 .69-.56 1.25-1.25 1.25H4.75c-.69 0-1.25-.56-1.25-1.25v-2.5Z" />
                    </svg>
                    Importar de CyberTracker
                </x-button>

                <x-button
                    href="{{ route('projects.create') }}"
                    wire:navigate
                >
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                    </svg>
                    Nuevo proyecto
                </x-button>
            </div>
        @endcan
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
            wire:key="projects-feedback-{{ $feedbackKey }}"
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
                <p class="mt-0.5 text-xs text-text/55">Busca proyectos por nombre o descripción y filtra por estado.</p>
            </div>

            @if ($hasFilters)
                <button
                    type="button"
                    wire:click="clearFilters"
                    class="rounded-full px-3 py-1.5 text-xs font-semibold text-primary transition hover:bg-primary/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
                >
                    Limpiar filtros
                </button>
            @endif
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-input
                name="search"
                label="Buscar"
                placeholder="Nombre o descripción del proyecto"
                wire:model.live.debounce.300ms="search"
                autocomplete="off"
            />

            <x-select
                name="status"
                label="Estado"
                :options="$statusOptions"
                :selected="$status"
                wire:model.live="status"
            />
        </div>
    </x-card>

    @if ($projects->isEmpty())
        <x-card padding="px-6 py-14 text-center sm:px-8">
            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-background text-primary" aria-hidden="true">
                <x-project-icon name="folder" class="h-7 w-7" />
            </span>

            @if ($status === 'trashed' && ! $hasSearch)
                <h3 class="mt-4 text-base font-semibold text-text">No hay proyectos eliminados</h3>
                <p class="mx-auto mt-2 max-w-md text-sm leading-relaxed text-text/60">
                    Los proyectos que elimines aparecerán aquí para que puedas restaurarlos cuando lo necesites.
                </p>
                <div class="mt-5 flex justify-center">
                    <x-button variant="secondary" wire:click="clearFilters">Ver todos los proyectos</x-button>
                </div>
            @elseif ($hasFilters)
                <h3 class="mt-4 text-base font-semibold text-text">Sin resultados</h3>
                <p class="mx-auto mt-2 max-w-md text-sm leading-relaxed text-text/60">
                    No se encontraron proyectos que coincidan con la búsqueda o el estado seleccionado. Prueba con otro término o cambia el filtro.
                </p>
                <div class="mt-5 flex justify-center">
                    <x-button variant="secondary" wire:click="clearFilters">Limpiar filtros</x-button>
                </div>
            @else
                <h3 class="mt-4 text-base font-semibold text-text">Aún no hay proyectos</h3>
                <p class="mx-auto mt-2 max-w-md text-sm leading-relaxed text-text/60">
                    Crea el primer proyecto para organizar el trabajo de campo y sus trabajadores.
                </p>
                @can('create', \App\Models\Project::class)
                    <div class="mt-5 flex justify-center">
                        <x-button href="{{ route('projects.create') }}" wire:navigate>Crear proyecto</x-button>
                    </div>
                @endcan
            @endif
        </x-card>
    @else
        <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($projects as $project)
                <article
                    wire:key="project-card-{{ $project->id }}"
                    class="flex flex-col overflow-hidden rounded-3xl border border-border bg-surface shadow-soft transition hover:-translate-y-0.5 hover:shadow-soft"
                >
                    <div class="h-1.5 w-full" style="background-color: {{ $project->colorHex() }}" aria-hidden="true"></div>

                    <div class="flex flex-1 flex-col p-5 sm:p-6">
                        <div class="flex items-start justify-between gap-3">
                            <span
                                class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl text-white shadow-soft-sm"
                                style="background-color: {{ $project->colorHex() }}"
                                aria-hidden="true"
                            >
                                <x-project-icon :name="$project->icon" class="h-6 w-6" />
                            </span>

                            <div class="flex flex-wrap justify-end gap-1.5">
                                @if ($project->trashed())
                                    <x-badge variant="danger">Eliminado</x-badge>
                                @elseif ($project->status === \App\Models\Project::STATUS_ACTIVE)
                                    <x-badge variant="accent">Activo</x-badge>
                                @elseif ($project->status === \App\Models\Project::STATUS_ARCHIVED)
                                    <x-badge variant="neutral">Archivado</x-badge>
                                @else
                                    <x-badge variant="warning">Borrador</x-badge>
                                @endif
                            </div>
                        </div>

                        <h3 class="mt-4 text-lg font-bold tracking-tight text-text">{{ $project->name }}</h3>
                        <p class="mt-1.5 line-clamp-2 text-sm leading-relaxed text-text/65">
                            {{ $project->description ?: 'Sin descripción.' }}
                        </p>

                        <dl class="mt-4 grid grid-cols-2 gap-3 rounded-2xl bg-background/60 p-3 text-xs">
                            <div>
                                <dt class="font-medium uppercase tracking-wide text-text/50">Trabajadores</dt>
                                <dd class="mt-1 font-semibold text-text">{{ $project->workers_count }}</dd>
                            </div>
                            <div>
                                <dt class="font-medium uppercase tracking-wide text-text/50">Fechas</dt>
                                <dd class="mt-1 font-medium text-text/75">
                                    @if ($project->start_date || $project->end_date)
                                        {{ $project->start_date?->locale('es')->translatedFormat('d M Y') ?? '—' }}
                                        —
                                        {{ $project->end_date?->locale('es')->translatedFormat('d M Y') ?? '—' }}
                                    @else
                                        Sin definir
                                    @endif
                                </dd>
                            </div>
                        </dl>

                        <div class="mt-5 flex flex-wrap items-center gap-2 border-t border-border pt-4">
                            @if ($project->trashed())
                                <p class="mr-auto text-xs text-text/50">
                                    Eliminado
                                    @if ($project->deleted_at)
                                        {{ $project->deleted_at->locale('es')->translatedFormat('d M Y') }}
                                    @endif
                                </p>

                                @can('restore', $project)
                                    <x-button
                                        size="sm"
                                        wire:click="restoreProject({{ $project->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="restoreProject"
                                    >
                                        <span wire:loading.remove wire:target="restoreProject">Restaurar</span>
                                        <span wire:loading wire:target="restoreProject">Restaurando...</span>
                                    </x-button>
                                @endcan
                            @else
                                <x-button
                                    href="{{ route('projects.show', $project) }}"
                                    wire:navigate
                                    variant="secondary"
                                    size="sm"
                                >
                                    Ver detalle
                                </x-button>

                                @can('update', $project)
                                    <x-button
                                        variant="ghost"
                                        size="sm"
                                        wire:click="editProject({{ $project->id }})"
                                    >
                                        Editar
                                    </x-button>

                                    @if ($project->status === \App\Models\Project::STATUS_DRAFT)
                                        <x-button
                                            variant="accent"
                                            size="sm"
                                            wire:click="activateProject({{ $project->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="activateProject"
                                        >
                                            Activar
                                        </x-button>
                                    @endif
                                @endcan

                                @can('create', \App\Models\Project::class)
                                    <x-button
                                        variant="ghost"
                                        size="sm"
                                        wire:click="duplicateProject({{ $project->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="duplicateProject"
                                    >
                                        Duplicar
                                    </x-button>
                                @endcan

                                @can('archive', $project)
                                    @if ($project->isArchived())
                                        <x-button
                                            variant="primary"
                                            size="sm"
                                            wire:click="restoreArchivedProject({{ $project->id }})"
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
                                            wire:click="archiveProject({{ $project->id }})"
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
                                        wire:click="deleteProject({{ $project->id }})"
                                        wire:confirm="¿Eliminar este proyecto? Podrás restaurarlo desde el filtro Eliminados."
                                        wire:loading.attr="disabled"
                                        wire:target="deleteProject"
                                    >
                                        Eliminar
                                    </x-button>
                                @endcan
                            @endif
                        </div>
                    </div>
                </article>
            @endforeach
        </div>

        {{ $projects->links('livewire.projects.partials.pagination') }}
    @endif

    <x-modal name="project-edit-modal" title="Editar proyecto" max-width="3xl">
        <form wire:submit="saveProject" class="space-y-5" novalidate>
            <div class="rounded-2xl border-2 border-primary/20 bg-primary/5 p-4">
                <x-select
                    name="editStatus"
                    label="Estado del proyecto"
                    :options="$projectStatusOptions"
                    :selected="$editStatus"
                    wire:model.live="editStatus"
                    hint="Puedes cambiar rápidamente entre Borrador, Activo y Archivado."
                    required
                />
            </div>

            <x-input
                name="editName"
                label="Nombre del proyecto"
                wire:model="editName"
                autocomplete="off"
                required
            />

            <x-textarea
                name="editDescription"
                label="Descripción"
                wire:model="editDescription"
                rows="4"
                hint="Opcional. Máximo 2000 caracteres."
            />

            <div class="grid gap-5 sm:grid-cols-2">
                <x-select
                    name="editIcon"
                    label="Icono"
                    :options="$iconOptions"
                    :selected="$editIcon"
                    wire:model.live="editIcon"
                    required
                />

                <div>
                    <label for="edit-color" class="mb-1.5 block text-sm font-medium text-text">Color</label>
                    <div class="flex items-center gap-3">
                        <input
                            id="edit-color"
                            type="color"
                            wire:model.live="editColor"
                            class="h-12 w-16 rounded-2xl border border-border bg-surface p-1"
                        >
                        <span class="text-sm font-semibold uppercase text-text">{{ $editColor }}</span>
                    </div>
                    @error('editColor')
                        <p class="mt-1.5 text-sm text-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <x-input name="editStartDate" type="date" label="Fecha de inicio" wire:model="editStartDate" />
                <x-input name="editEndDate" type="date" label="Fecha de fin" wire:model="editEndDate" />
            </div>

            <div class="flex flex-col-reverse gap-3 border-t border-border pt-5 sm:flex-row sm:justify-end">
                <x-button type="button" variant="secondary" wire:click="closeProjectEditor">
                    Cancelar
                </x-button>
                <x-button type="submit" wire:loading.attr="disabled" wire:target="saveProject">
                    <span wire:loading.remove wire:target="saveProject">Guardar cambios</span>
                    <span wire:loading wire:target="saveProject">Guardando...</span>
                </x-button>
            </div>
        </form>
    </x-modal>
</div>
