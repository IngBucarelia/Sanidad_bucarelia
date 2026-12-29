<div class="space-y-6">
    @if ($feedbackMessage !== '')
        <x-alert wire:key="workers-feedback-{{ $feedbackKey }}" :variant="$feedbackType === 'error' ? 'danger' : 'success'" title="Trabajadores" dismissible>
            {{ $feedbackMessage }}
        </x-alert>
    @endif

    @if ($canManage)
        <div class="grid gap-5 xl:grid-cols-2">
            <section class="rounded-3xl border border-primary/20 bg-primary/5 p-5 sm:p-6">
                <h2 class="text-lg font-semibold text-text">Agregar trabajador global</h2>
                <p class="mt-1 text-sm text-text/60">La cédula es única y luego puedes asignar a la persona a uno o más proyectos.</p>
                <form wire:submit="createWorker" class="mt-5 grid gap-4 md:grid-cols-[1fr_2fr_auto] md:items-end" novalidate>
                    <x-input name="documentNumber" label="Cédula" inputmode="numeric" placeholder="Ej. 1030123456" wire:model="documentNumber" />
                    <x-input name="name" label="Nombre completo" placeholder="Nombre completo" wire:model="name" />
                    <x-button type="submit" wire:loading.attr="disabled" wire:target="createWorker">Agregar</x-button>
                </form>
            </section>

            <section class="rounded-3xl border border-border bg-surface p-5 sm:p-6">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-semibold text-text">Importar trabajadores por CSV</h2>
                        <p class="mt-1 text-sm text-text/60">
                            Columnas: <strong>cédula, nombre, proyectos</strong>. Separa varios proyectos con <strong>|</strong>.
                            Si omites proyectos, solo se crea o actualiza el trabajador.
                        </p>
                    </div>
                    <x-badge variant="neutral">Máx. 2 MB</x-badge>
                </div>

                <label for="workers-csv" class="mt-4 block text-sm font-medium text-text">Archivo CSV</label>
                <input
                    id="workers-csv"
                    type="file"
                    accept=".csv,text/csv,text/plain"
                    wire:model="csvFile"
                    class="mt-2 block w-full cursor-pointer rounded-2xl border border-border bg-background/40 text-sm text-text file:mr-4 file:border-0 file:bg-surface file:px-4 file:py-2.5 file:text-sm file:font-semibold file:text-primary"
                >
                @error('csvFile')
                    <p class="mt-2 text-sm text-danger">{{ $message }}</p>
                @enderror

                @if (count($importRows) > 0)
                    <div class="mt-4 flex flex-wrap items-center gap-2 text-xs">
                        <x-badge variant="accent">{{ $validImportCount }} válidos</x-badge>
                        @if ($invalidImportCount > 0)
                            <x-badge variant="danger">{{ $invalidImportCount }} con errores</x-badge>
                        @endif
                    </div>
                    <div class="mt-3 max-h-56 overflow-auto rounded-2xl border border-border">
                        <table class="min-w-full divide-y divide-border text-left text-xs">
                            <thead class="sticky top-0 bg-background">
                                <tr>
                                    <th class="px-3 py-2">Cédula</th>
                                    <th class="px-3 py-2">Nombre</th>
                                    <th class="px-3 py-2">Proyectos</th>
                                    <th class="px-3 py-2">Estado</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                @foreach ($importRows as $row)
                                    <tr wire:key="worker-import-{{ $row['line'] }}" class="{{ $row['valid'] ? '' : 'bg-danger/5' }}">
                                        <td class="px-3 py-2 font-mono">{{ $row['document_number'] ?: '—' }}</td>
                                        <td class="px-3 py-2">{{ $row['name'] ?: '—' }}</td>
                                        <td class="px-3 py-2">{{ $row['projects'] ?: 'Sin asignar' }}</td>
                                        <td class="px-3 py-2 {{ $row['valid'] ? 'text-primary' : 'text-danger' }}">
                                            {{ $row['valid'] ? 'Listo' : $row['error'] }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <x-button
                            wire:click="confirmImport"
                            wire:confirm="¿Crear o actualizar los trabajadores válidos y agregarles estos proyectos?"
                            :disabled="$validImportCount === 0"
                        >
                            Importar {{ $validImportCount }}
                        </x-button>
                        <x-button variant="secondary" wire:click="clearImport">Cancelar</x-button>
                    </div>
                @endif
            </section>
        </div>
    @endif

    <section class="overflow-hidden rounded-3xl border border-border bg-surface">
        <div class="border-b border-border p-5 sm:px-6">
            <div>
                <h2 class="font-semibold text-text">Catálogo global</h2>
                <p class="mt-0.5 text-xs text-text/55">{{ $workers->count() }} trabajador(es).</p>
            </div>

            <div class="mt-4 grid gap-3 lg:grid-cols-[minmax(0,1fr)_12rem_15rem_auto] lg:items-end">
                <div>
                    <label for="worker-search" class="mb-1.5 block text-sm font-medium text-text">Buscar</label>
                    <input
                        id="worker-search"
                        type="search"
                        wire:model.live.debounce.300ms="search"
                        placeholder="Nombre o cédula"
                        class="min-h-[42px] w-full rounded-2xl border border-border bg-background/50 px-4 text-sm text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                    >
                </div>

                <x-select
                    name="workerStatus"
                    label="Estado"
                    :options="['all' => 'Todos', 'active' => 'Activos', 'inactive' => 'Desactivados']"
                    :selected="$workerStatus"
                    wire:model.live="workerStatus"
                />

                <x-select
                    name="projectFilter"
                    label="Proyecto"
                    :options="['' => 'Todos los proyectos'] + $projects->pluck('name', 'id')->all()"
                    :selected="$projectFilter"
                    wire:model.live="projectFilter"
                />

                @if ($search !== '' || $workerStatus !== 'all' || $projectFilter !== '')
                    <x-button variant="secondary" wire:click="clearFilters">Limpiar</x-button>
                @endif
            </div>
        </div>

        @if ($canManage && $workers->isNotEmpty())
            <div class="flex flex-col gap-3 border-b border-border bg-background/40 px-5 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                <div class="flex flex-wrap items-center gap-2">
                    <x-button variant="secondary" size="sm" wire:click="selectAllVisible">
                        Seleccionar visibles
                    </x-button>
                    @if ($selectedWorkerCount > 0)
                        <x-button variant="ghost" size="sm" wire:click="clearSelection">Limpiar selección</x-button>
                        <span class="text-xs font-semibold text-text/60">{{ $selectedWorkerCount }} seleccionado(s)</span>
                    @endif
                </div>
                <x-button
                    size="sm"
                    wire:click="openBulkAssignment"
                    :disabled="$selectedWorkerCount === 0"
                >
                    Asignar proyectos
                </x-button>
            </div>
        @endif

        @if ($workers->isEmpty())
            <div class="p-10 text-center text-sm text-text/60">No hay trabajadores que coincidan con la búsqueda.</div>
        @else
            <ul class="divide-y divide-border">
                @foreach ($workers as $worker)
                    <li wire:key="worker-{{ $worker->id }}" class="flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                        <div class="flex min-w-0 items-start gap-3">
                            @if ($canManage)
                                <input
                                    type="checkbox"
                                    value="{{ $worker->id }}"
                                    wire:model.live="selectedWorkerIds"
                                    aria-label="Seleccionar a {{ $worker->name }}"
                                    class="mt-1 h-4 w-4 rounded border-border text-primary focus:ring-primary/30"
                                >
                            @endif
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

    <x-modal name="worker-projects-modal" title="Asignar proyectos" max-width="3xl">
        <div class="space-y-5">
            <div>
                <p class="text-xs font-bold uppercase tracking-wide text-primary">Trabajadores</p>
                <h2 class="mt-1 text-lg font-semibold text-text">{{ $assignmentTitle ?: 'Selección' }}</h2>
                <p class="mt-1 text-sm text-text/60">
                    Puedes agregar proyectos sin alterar los actuales o reemplazar todas sus asignaciones.
                </p>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <label class="flex cursor-pointer items-start gap-3 rounded-2xl border-2 p-4 {{ $assignmentMode === 'add' ? 'border-primary bg-primary/5' : 'border-border bg-background/40' }}">
                    <input type="radio" wire:model.live="assignmentMode" value="add" class="mt-1 text-primary focus:ring-primary/30">
                    <span>
                        <span class="block text-sm font-semibold text-text">Agregar proyectos</span>
                        <span class="mt-1 block text-xs text-text/60">Conserva las asignaciones que ya existen.</span>
                    </span>
                </label>
                <label class="flex cursor-pointer items-start gap-3 rounded-2xl border-2 p-4 {{ $assignmentMode === 'replace' ? 'border-primary bg-primary/5' : 'border-border bg-background/40' }}">
                    <input type="radio" wire:model.live="assignmentMode" value="replace" class="mt-1 text-primary focus:ring-primary/30">
                    <span>
                        <span class="block text-sm font-semibold text-text">Reemplazar asignaciones</span>
                        <span class="mt-1 block text-xs text-text/60">Deja activos únicamente los proyectos marcados.</span>
                    </span>
                </label>
            </div>
            @error('assignmentMode')
                <p class="text-sm text-danger">{{ $message }}</p>
            @enderror

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($projects as $project)
                    <label class="flex items-center gap-3 rounded-2xl border border-border bg-background/40 p-3 text-sm font-medium text-text">
                        <input type="checkbox" wire:model="projectIds" value="{{ $project->id }}" class="h-4 w-4 rounded border-border text-primary focus:ring-primary/30">
                        <span>{{ $project->name }}</span>
                    </label>
                @endforeach
            </div>
            @error('projectIds')
                <p class="text-sm text-danger">{{ $message }}</p>
            @enderror
            @error('projectIds.*')
                <p class="text-sm text-danger">{{ $message }}</p>
            @enderror

            <div class="flex flex-col-reverse gap-3 border-t border-border pt-5 sm:flex-row sm:justify-end">
                <x-button variant="secondary" wire:click="cancelProjects">Cancelar</x-button>
                <x-button wire:click="saveProjects" wire:loading.attr="disabled" wire:target="saveProjects">
                    Guardar asignaciones
                </x-button>
            </div>
        </div>
    </x-modal>
</div>
