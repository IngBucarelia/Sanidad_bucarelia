<div class="space-y-6">
    @if ($feedbackMessage !== '')
        <x-alert wire:key="workers-feedback-{{ $feedbackKey }}" :variant="$feedbackType === 'error' ? 'danger' : 'success'" title="Trabajadores" dismissible>
            {{ $feedbackMessage }}
        </x-alert>
    @endif

    @if ($canManage)
        <section class="rounded-3xl border border-primary/20 bg-primary/5 p-5 sm:p-6">
            <h2 class="text-lg font-semibold text-text">Agregar trabajador global</h2>
            <p class="mt-1 text-sm text-text/60">La cédula es única y luego puedes asignar a la persona a uno o más proyectos.</p>
            <form wire:submit="createWorker" class="mt-5 grid gap-4 md:grid-cols-[1fr_2fr_auto] md:items-end" novalidate>
                <x-input name="documentNumber" label="Cédula" inputmode="numeric" placeholder="Ej. 1030123456" wire:model="documentNumber" />
                <x-input name="name" label="Nombre completo" placeholder="Nombre completo" wire:model="name" />
                <x-button type="submit" wire:loading.attr="disabled" wire:target="createWorker">Agregar</x-button>
            </form>
        </section>
    @endif

    <section class="overflow-hidden rounded-3xl border border-border bg-surface">
        <div class="flex flex-col gap-3 border-b border-border p-5 sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <div>
                <h2 class="font-semibold text-text">Catálogo global</h2>
                <p class="mt-0.5 text-xs text-text/55">{{ $workers->count() }} trabajador(es).</p>
            </div>
            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="Buscar por nombre o cédula"
                aria-label="Buscar trabajador"
                class="min-h-[42px] w-full rounded-2xl border border-border bg-background/50 px-4 text-sm text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20 sm:max-w-xs"
            >
        </div>

        @if ($workers->isEmpty())
            <div class="p-10 text-center text-sm text-text/60">No hay trabajadores que coincidan con la búsqueda.</div>
        @else
            <ul class="divide-y divide-border">
                @foreach ($workers as $worker)
                    <li wire:key="worker-{{ $worker->id }}" class="flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="font-semibold text-text">{{ $worker->name }}</p>
                                <x-badge :variant="$worker->is_active ? 'accent' : 'neutral'">
                                    {{ $worker->is_active ? 'Activo' : 'Inactivo' }}
                                </x-badge>
                            </div>
                            <p class="mt-1 font-mono text-xs text-text/55">{{ $worker->document_number }}</p>
                            <p class="mt-1 text-xs text-text/55">{{ $worker->active_projects_count }} proyecto(s) asignado(s).</p>
                        </div>

                        @if ($canManage)
                            <div class="flex flex-wrap gap-2">
                                <x-button variant="secondary" size="sm" wire:click="editProjects({{ $worker->id }})">
                                    Asignar proyectos
                                </x-button>
                                <x-button
                                    :variant="$worker->is_active ? 'danger' : 'primary'"
                                    size="sm"
                                    wire:click="toggleWorker({{ $worker->id }})"
                                    wire:confirm="{{ $worker->is_active ? '¿Desactivar este trabajador globalmente?' : '¿Activar nuevamente este trabajador?' }}"
                                >
                                    {{ $worker->is_active ? 'Desactivar' : 'Activar' }}
                                </x-button>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @if ($editingWorker)
        <section class="rounded-3xl border-2 border-primary/25 bg-surface p-5 shadow-soft sm:p-6">
            <h2 class="text-lg font-semibold text-text">Proyectos de {{ $editingWorker->name }}</h2>
            <p class="mt-1 text-sm text-text/60">Marca los proyectos en los que esta cédula puede registrar datos.</p>
            <div class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($projects as $project)
                    <label class="flex items-center gap-3 rounded-2xl border border-border bg-background/40 p-3 text-sm font-medium text-text">
                        <input type="checkbox" wire:model="projectIds" value="{{ $project->id }}" class="h-4 w-4 rounded border-border text-primary focus:ring-primary/30">
                        <span>{{ $project->name }}</span>
                    </label>
                @endforeach
            </div>
            <div class="mt-5 flex flex-wrap gap-2">
                <x-button wire:click="saveProjects">Guardar asignaciones</x-button>
                <x-button variant="secondary" wire:click="cancelProjects">Cancelar</x-button>
            </div>
        </section>
    @endif
</div>
