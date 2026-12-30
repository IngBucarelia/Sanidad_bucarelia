@php
    $projectOptions = $projects->mapWithKeys(fn ($item) => [
        $item->id => $item->name.($item->status === \App\Models\Project::STATUS_ARCHIVED ? ' (archivado)' : ''),
    ])->all();
    $reportOptions = $reports->mapWithKeys(fn ($report) => [$report->id => $report->name])->all();
@endphp

<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="max-w-3xl">
            <p class="text-sm font-semibold uppercase tracking-[0.18em] text-primary">Módulos</p>
            <h2 class="mt-1 text-2xl font-bold tracking-tight text-text sm:text-3xl">Registros de campo</h2>
            <p class="mt-2 text-sm leading-relaxed text-text/65">
                Crea reportes por proyecto y agrupa en una misma columna los datos del registro y las respuestas de una o varias pantallas.
            </p>
        </div>

        @if ($project && ! $editing && $canCreate)
            <x-button wire:click="startCreateReport" wire:loading.attr="disabled" wire:target="startCreateReport">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                </svg>
                Crear reporte nuevo
            </x-button>
        @endif
    </div>

    @if ($feedbackMessage !== '')
        <x-alert
            wire:key="field-reports-feedback-{{ $feedbackKey }}"
            :variant="$feedbackType === 'error' ? 'danger' : 'success'"
            :title="$feedbackType === 'error' ? 'No se pudo completar la acción' : 'Operación exitosa'"
            dismissible
        >
            {{ $feedbackMessage }}
        </x-alert>
    @endif

    <x-card padding="p-4 sm:p-5">
        <div class="grid gap-4 lg:grid-cols-2">
            <x-select
                name="selectedProjectId"
                label="Proyecto"
                placeholder="Selecciona un proyecto"
                :options="$projectOptions"
                :selected="$selectedProjectId"
                wire:model.live="selectedProjectId"
            />

            <x-select
                name="selectedReportId"
                label="Reporte"
                :placeholder="$project ? 'Selecciona un reporte' : 'Selecciona primero un proyecto'"
                :options="$reportOptions"
                :selected="$selectedReportId"
                wire:model.live="selectedReportId"
                :disabled="! $project || $editing"
            />
        </div>
    </x-card>

    @if (! $project)
        <x-card padding="px-6 py-16 text-center sm:px-8">
            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-primary/10 text-primary" aria-hidden="true">
                <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M15.666 3.888A2.25 2.25 0 0 0 13.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612a.75.75 0 0 1-.75.75H9a.75.75 0 0 1-.75-.75c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 0 1-2.25 2.25H6.75A2.25 2.25 0 0 1 4.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 0 1 1.927-.184" />
                </svg>
            </span>
            <h3 class="mt-4 text-base font-semibold text-text">Selecciona un proyecto</h3>
            <p class="mx-auto mt-2 max-w-lg text-sm leading-relaxed text-text/60">
                Después podrás escoger uno de sus reportes o crear una nueva estructura de columnas para consultar los registros de campo.
            </p>
        </x-card>
    @elseif ($editing)
        <form wire:submit="saveReport" class="space-y-6" novalidate>
            <x-card padding="p-5 sm:p-6">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-primary">
                            {{ $editingReportId !== null ? 'Editar reporte' : 'Nuevo reporte' }}
                        </p>
                        <h3 class="mt-1 text-xl font-bold text-text">
                            {{ $project->name }}
                        </h3>
                    </div>
                    <x-badge variant="accent">{{ count($columns) }} {{ count($columns) === 1 ? 'columna' : 'columnas' }}</x-badge>
                </div>

                <div class="mt-5 grid gap-4">
                    <x-input
                        name="reportName"
                        label="Nombre del reporte"
                        placeholder="Ej. Seguimiento de lotes"
                        wire:model="reportName"
                        required
                    />

                    <div>
                        <label for="report-description" class="mb-1.5 block text-sm font-medium text-text">Descripción</label>
                        <textarea
                            id="report-description"
                            rows="3"
                            wire:model="reportDescription"
                            placeholder="Describe el objetivo o uso de este reporte."
                            class="block w-full rounded-2xl border border-border bg-surface px-4 py-3 text-sm text-text placeholder:text-text/40 shadow-soft-sm transition focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                        ></textarea>
                        @error('reportDescription')
                            <p class="mt-1.5 text-sm text-danger">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </x-card>

            <div class="space-y-4">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h3 class="text-lg font-semibold text-text">Columnas del reporte</h3>
                        <p class="mt-1 text-sm text-text/60">
                            Agrega, edita o arrastra las columnas para definir el contenido y el orden del reporte.
                        </p>
                    </div>
                    <x-button type="button" wire:click="openCreateColumnModal">
                        Agregar columna
                    </x-button>
                </div>

                @if ($columns === [])
                    <x-alert variant="warning" title="Todavía no hay columnas">
                        Agrega una columna y selecciona en el modal los datos que debe mostrar.
                    </x-alert>
                @else
                    <div
                        x-data="{ dragging: null }"
                        class="space-y-3"
                        aria-label="Columnas del reporte. Arrastra el control de cada tarjeta para cambiar el orden."
                    >
                        @foreach ($columns as $columnIndex => $column)
                            @php
                                $columnSources = array_map(
                                    fn ($sourceId) => $sourceLabels[(string) $sourceId] ?? 'Fuente no disponible',
                                    $column['screen_ids'] ?? [],
                                );
                            @endphp

                            <article
                                wire:key="field-report-column-{{ $columnIndex }}-{{ md5($column['label'].implode('|', $column['screen_ids'] ?? [])) }}"
                                x-on:dragover.prevent
                                x-on:drop.prevent="if (dragging !== null) { $wire.reorderColumns(dragging, {{ $columnIndex }}) }; dragging = null"
                                class="rounded-2xl border border-border bg-surface p-4 shadow-soft-sm transition"
                                :class="dragging === {{ $columnIndex }} ? 'opacity-50 ring-2 ring-primary/30' : ''"
                            >
                                <div class="flex items-start gap-3">
                                    <span
                                        draggable="true"
                                        x-on:dragstart="$event.dataTransfer.effectAllowed = 'move'; $event.dataTransfer.setData('text/plain', '{{ $columnIndex }}'); dragging = {{ $columnIndex }}"
                                        x-on:dragend="dragging = null"
                                        class="flex h-9 w-7 shrink-0 cursor-grab items-center justify-center rounded-lg text-text/35 transition hover:bg-background hover:text-primary active:cursor-grabbing focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
                                        title="Arrastrar para cambiar de posición"
                                        aria-label="Arrastrar columna {{ $column['label'] }}"
                                        role="button"
                                        tabindex="0"
                                    >
                                        <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                            <path d="M6.5 4a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5Zm7 0a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5ZM6.5 11.25a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5Zm7 0a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5Zm-7 7.25a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5Zm7 0a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5Z" />
                                        </svg>
                                    </span>

                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-bold text-white">
                                        {{ $columnIndex + 1 }}
                                    </span>

                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                            <div class="min-w-0">
                                                <h4 class="truncate font-semibold text-text">{{ $column['label'] }}</h4>
                                                <p class="mt-1 text-xs text-text/55">
                                                    {{ count($column['screen_ids'] ?? []) }}
                                                    {{ count($column['screen_ids'] ?? []) === 1 ? 'fuente seleccionada' : 'fuentes seleccionadas' }}
                                                </p>
                                            </div>

                                            <div class="flex shrink-0 items-center gap-2">
                                                <x-button type="button" variant="secondary" size="sm" wire:click="openEditColumnModal({{ $columnIndex }})">
                                                    Editar
                                                </x-button>
                                                <button
                                                    type="button"
                                                    wire:click="removeColumn({{ $columnIndex }})"
                                                    class="rounded-full px-3 py-1.5 text-xs font-semibold text-danger transition hover:bg-danger/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-danger/30"
                                                >
                                                    Quitar
                                                </button>
                                            </div>
                                        </div>

                                        <details class="mt-3 rounded-xl bg-background/55">
                                            <summary class="cursor-pointer list-none px-3 py-2.5 text-sm font-medium text-primary focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30">
                                                <span class="flex items-center justify-between gap-2">
                                                    <span>Ver información que contiene</span>
                                                    <svg class="h-4 w-4 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                        <path fill-rule="evenodd" d="M5.22 7.22a.75.75 0 0 1 1.06 0L10 10.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0l-4.25-4.25a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                                                    </svg>
                                                </span>
                                            </summary>
                                            <div class="border-t border-border px-3 py-3">
                                                <div class="flex flex-wrap gap-2">
                                                    @foreach ($columnSources as $sourceLabel)
                                                        <x-badge variant="neutral">{{ $sourceLabel }}</x-badge>
                                                    @endforeach
                                                </div>
                                            </div>
                                        </details>
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="flex flex-col-reverse gap-3 border-t border-border pt-5 sm:flex-row sm:justify-end">
                <x-button type="button" variant="secondary" wire:click="cancelEditor">
                    Cancelar
                </x-button>
                <x-button type="submit" wire:loading.attr="disabled" wire:target="saveReport">
                    <span wire:loading.remove wire:target="saveReport">Guardar reporte</span>
                    <span wire:loading wire:target="saveReport">Guardando...</span>
                </x-button>
            </div>
        </form>
    @elseif ($reports->isEmpty())
        <x-card padding="px-6 py-16 text-center sm:px-8">
            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-primary/10 text-primary" aria-hidden="true">
                <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3.75 3.75v16.5h16.5V3.75H3.75Zm0 4.5h16.5M9 8.25v12m-5.25-7.5h16.5m-16.5 3.75h16.5" />
                </svg>
            </span>
            <h3 class="mt-4 text-base font-semibold text-text">Este proyecto no tiene reportes</h3>
            <p class="mx-auto mt-2 max-w-lg text-sm leading-relaxed text-text/60">
                Crea el primer reporte, define sus columnas y selecciona las fuentes que aportarán cada dato.
            </p>
            @if ($canCreate)
                <div class="mt-5 flex justify-center">
                    <x-button wire:click="startCreateReport">Crear reporte nuevo</x-button>
                </div>
            @endif
        </x-card>
    @elseif (! $selectedReport)
        <section class="space-y-4">
            <div>
                <h3 class="text-lg font-semibold text-text">Reportes disponibles</h3>
                <p class="mt-1 text-sm text-text/60">Selecciona el reporte que deseas consultar.</p>
            </div>

            <div class="grid gap-4 lg:grid-cols-2 xl:grid-cols-3">
                @foreach ($reports as $report)
                    <button
                        type="button"
                        wire:click="selectReport({{ $report->id }})"
                        class="rounded-3xl border border-border bg-surface p-5 text-left shadow-soft transition hover:-translate-y-0.5 hover:border-primary/30 hover:shadow-soft focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 sm:p-6"
                    >
                        <span class="flex items-start justify-between gap-3">
                            <span class="min-w-0">
                                <span class="block text-base font-semibold text-text">{{ $report->name }}</span>
                                <span class="mt-1 block line-clamp-2 text-sm leading-relaxed text-text/60">
                                    {{ $report->description ?: 'Reporte personalizado del proyecto.' }}
                                </span>
                            </span>
                            <x-badge variant="accent">{{ $report->columns_count }}</x-badge>
                        </span>
                        <span class="mt-5 block border-t border-border pt-4 text-xs text-text/50">
                            Actualizado {{ $report->updated_at->locale('es')->diffForHumans() }}
                        </span>
                    </button>
                @endforeach
            </div>
        </section>
    @else
        <section class="space-y-5">
            <x-card padding="p-5 sm:p-6">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-xl font-bold text-text">{{ $selectedReport->name }}</h3>
                            <x-badge variant="accent">{{ $selectedReport->columns->count() }} {{ $selectedReport->columns->count() === 1 ? 'columna' : 'columnas' }}</x-badge>
                        </div>
                        <p class="mt-2 max-w-3xl text-sm leading-relaxed text-text/60">
                            {{ $selectedReport->description ?: 'Reporte personalizado de todos los registros del proyecto.' }}
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        @if ($canUpdate)
                            <x-button variant="secondary" wire:click="startEditReport">
                                Editar estructura
                            </x-button>
                        @endif
                        @if ($canExport)
                            <x-button
                                href="{{ route('field-reports.export', array_merge([
                                    'fieldReport' => $selectedReport->id,
                                ], $exportQuery)) }}"
                                variant="secondary"
                            >
                                Exportar CSV
                            </x-button>
                        @endif
                        @if ($canDelete)
                            <x-button
                                variant="ghost"
                                wire:click="deleteReport"
                                wire:confirm="¿Eliminar este reporte? Los registros del proyecto no se modificarán."
                            >
                                Eliminar
                            </x-button>
                        @endif
                    </div>
                </div>
            </x-card>

            <x-card padding="p-4 sm:p-5">
                <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h4 class="text-sm font-semibold text-text">Filtros del reporte</h4>
                        <p class="mt-1 text-xs text-text/55">
                            Los filtros seleccionados se mantienen al cambiar entre la tabla y el mapa.
                        </p>
                    </div>

                    @if ($hasFilters)
                        <button
                            type="button"
                            wire:click="clearFilters"
                            class="rounded-full px-3 py-1.5 text-xs font-semibold text-primary transition hover:bg-primary/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
                        >
                            Restablecer filtros
                        </button>
                    @endif
                </div>

                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7">
                    <x-input
                        type="date"
                        name="dateFrom"
                        label="Fecha desde"
                        wire:model.live="dateFrom"
                    />
                    <x-input
                        type="date"
                        name="dateTo"
                        label="Fecha hasta"
                        wire:model.live="dateTo"
                    />
                    <x-select
                        name="collectorId"
                        label="Usuario histórico"
                        placeholder="Todos"
                        :options="$collectors"
                        :selected="$collectorId"
                        wire:model.live="collectorId"
                    />
                    <x-select
                        name="workerDocument"
                        label="Trabajador"
                        placeholder="Todos"
                        :options="$workers"
                        :selected="$workerDocument"
                        wire:model.live="workerDocument"
                    />
                    <x-select
                        name="deviceId"
                        label="Dispositivo"
                        placeholder="Todos"
                        :options="$devices"
                        :selected="$deviceId"
                        wire:model.live="deviceId"
                    />
                    <x-select
                        name="choiceScreenId"
                        label="Pregunta de selección"
                        placeholder="Sin filtro"
                        :options="$choiceScreenOptions"
                        :selected="$choiceScreenId"
                        wire:model.live="choiceScreenId"
                    />
                    <x-select
                        name="choiceOptionKey"
                        label="Opción"
                        placeholder="Todas"
                        :options="$selectedScreenChoices"
                        :selected="$choiceOptionKey"
                        wire:model.live="choiceOptionKey"
                        :disabled="$choiceScreenId === ''"
                    />
                </div>

                @if ($dynamicFilterColumns !== [])
                    <details
                        class="mt-5 rounded-2xl border border-border bg-background/35"
                        @if ($columnFilters !== []) open @endif
                    >
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 text-sm font-semibold text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30">
                            <span>Filtros por columnas de la tabla</span>
                            <span class="flex items-center gap-2">
                                @if ($columnFilters !== [])
                                    <x-badge variant="accent">{{ count($columnFilters) }}</x-badge>
                                @endif
                                <svg class="h-4 w-4 text-text/45" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M5.22 7.22a.75.75 0 0 1 1.06 0L10 10.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0l-4.25-4.25a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                                </svg>
                            </span>
                        </summary>

                        <div class="space-y-4 border-t border-border px-4 py-4">
                            <p class="text-xs leading-relaxed text-text/55">
                                Las opciones se generan con los valores reales disponibles en este reporte, por ejemplo “Siembra”, lote o cualquier otra columna configurada.
                            </p>

                            @if ($columnFilters !== [])
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($columnFilters as $columnId => $filterValue)
                                        <span class="inline-flex max-w-full items-center gap-2 rounded-full border border-primary/20 bg-primary/10 py-1.5 pl-3 pr-1.5 text-xs font-semibold text-primary">
                                            <span class="truncate">
                                                {{ $dynamicFilterColumns[$columnId]['label'] ?? $selectedReport->columns->firstWhere('id', (int) $columnId)?->label ?? "Columna {$columnId}" }}:
                                                {{ $filterValue }}
                                            </span>
                                            <button
                                                type="button"
                                                wire:click="removeColumnFilter('{{ $columnId }}')"
                                                class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full transition hover:bg-primary/15 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
                                                aria-label="Quitar filtro {{ $filterValue }}"
                                            >
                                                <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                    <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                                                </svg>
                                            </button>
                                        </span>
                                    @endforeach
                                </div>
                            @endif

                            <div class="grid items-end gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]">
                                <x-select
                                    name="dynamicFilterColumnId"
                                    label="Columna"
                                    placeholder="Selecciona una columna"
                                    :options="$dynamicFilterColumnOptions"
                                    :selected="$dynamicFilterColumnId"
                                    wire:model.live="dynamicFilterColumnId"
                                />
                                <x-select
                                    name="dynamicFilterValue"
                                    label="Valor"
                                    placeholder="Selecciona un valor"
                                    :options="$dynamicFilterValues"
                                    :selected="$dynamicFilterValue"
                                    wire:model.live="dynamicFilterValue"
                                    :disabled="$dynamicFilterColumnId === ''"
                                />
                                <x-button
                                    type="button"
                                    wire:click="addColumnFilter"
                                    :disabled="$dynamicFilterColumnId === '' || $dynamicFilterValue === ''"
                                >
                                    Agregar filtro
                                </x-button>
                            </div>
                        </div>
                    </details>
                @endif
            </x-card>

            <x-card padding="p-0">
                <div class="flex flex-col gap-3 border-b border-border px-4 py-1 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                    <div class="flex gap-1 overflow-x-auto" role="tablist" aria-label="Vistas del reporte">
                        <button
                            type="button"
                            role="tab"
                            wire:click="selectReportView('table')"
                            aria-selected="{{ $activeView === 'table' ? 'true' : 'false' }}"
                            class="flex items-center gap-2 whitespace-nowrap border-b-2 px-4 py-3.5 text-sm font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary/30 {{ $activeView === 'table' ? 'border-primary text-primary' : 'border-transparent text-text/55 hover:text-text' }}"
                        >
                            Tabla
                            <span class="rounded-full bg-background px-2 py-0.5 text-[11px]">{{ $records?->total() ?? 0 }}</span>
                        </button>
                        <button
                            type="button"
                            role="tab"
                            wire:click="selectReportView('map')"
                            aria-selected="{{ $activeView === 'map' ? 'true' : 'false' }}"
                            class="flex items-center gap-2 whitespace-nowrap border-b-2 px-4 py-3.5 text-sm font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary/30 {{ $activeView === 'map' ? 'border-primary text-primary' : 'border-transparent text-text/55 hover:text-text' }}"
                        >
                            Mapa
                            <span class="rounded-full bg-background px-2 py-0.5 text-[11px]">{{ $locatedRecordsCount }}</span>
                        </button>
                    </div>

                    <div class="flex items-center gap-2 py-2">
                        <label for="report-per-page" class="whitespace-nowrap text-xs font-medium text-text/60">
                            Registros por página
                        </label>
                        <select
                            id="report-per-page"
                            wire:model.live="perPage"
                            class="rounded-xl border border-border bg-surface py-1.5 pl-3 pr-8 text-xs font-semibold text-text shadow-soft-sm focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                        >
                            @foreach ($pageSizeOptions as $pageSize)
                                <option value="{{ $pageSize }}">{{ $pageSize }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div
                    wire:key="field-report-table-panel"
                    role="tabpanel"
                    @class(['hidden' => $activeView !== 'table'])
                >
                    @if ($reportRows->isEmpty())
                        <div class="px-6 py-14 text-center">
                            <h4 class="text-base font-semibold text-text">No hay registros para mostrar</h4>
                            <p class="mt-2 text-sm text-text/60">
                                No se encontraron registros del proyecto con los filtros seleccionados.
                            </p>
                        </div>
                    @else
                        <div class="overflow-x-auto">
                            <table class="min-w-max w-full border-collapse text-left text-sm">
                                <thead class="bg-background/80">
                                    <tr class="border-b border-border">
                                        @foreach ($selectedReport->columns as $column)
                                            <th wire:key="report-heading-{{ $column->id }}" class="min-w-44 px-4 py-3 font-semibold text-text">
                                                {{ $column->label }}
                                            </th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-border">
                                    @foreach ($reportRows as $row)
                                        <tr wire:key="field-record-row-{{ $row['id'] }}" class="bg-surface transition hover:bg-background/40">
                                            @foreach ($row['columns'] as $columnIndex => $columnValue)
                                                <td wire:key="report-cell-{{ $row['id'] }}-{{ $columnIndex }}" class="max-w-80 whitespace-normal px-4 py-3 text-text/75">
                                                    {{ $columnValue !== '' ? $columnValue : '—' }}
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div class="border-t border-border px-4 py-3 sm:px-5">
                            {{ $records->links() }}
                        </div>
                    @endif
                </div>

                <div
                    wire:key="field-report-map-panel"
                    role="tabpanel"
                    @class(['hidden' => $activeView !== 'map'])
                >
                    <div class="space-y-3 p-3 sm:p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2 px-1">
                            <div>
                                <h4 class="text-sm font-semibold text-text">Mapa de registros del proyecto</h4>
                                <p class="mt-0.5 text-xs text-text/55">
                                    {{ $locatedRecordsCount }} {{ $locatedRecordsCount === 1 ? 'registro' : 'registros' }} con coordenadas válidas.
                                </p>
                            </div>
                            <x-badge variant="accent">{{ $records?->total() ?? 0 }} filtrados</x-badge>
                        </div>

                        <div
                            wire:ignore
                            x-data="projectRecordsMap(@js($mapPoints), false)"
                            x-on:project-records-map-updated.window="updatePoints($event.detail.points || [])"
                            x-on:field-report-map-shown.window="showMap()"
                            class="relative overflow-hidden rounded-2xl border border-border"
                        >
                            <div x-ref="mapContainer" class="z-0 h-[420px] w-full bg-background/60 sm:h-[520px]"></div>

                            <div
                                x-show="pointCount === 0"
                                x-cloak
                                class="pointer-events-none absolute inset-0 flex items-center justify-center bg-surface/75 p-4 text-center backdrop-blur-[1px]"
                            >
                                <p class="max-w-md rounded-2xl border border-border bg-surface px-4 py-3 text-sm font-medium text-text/65 shadow-soft-sm">
                                    No hay registros con ubicación GPS válida para los filtros seleccionados.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </x-card>
        </section>
    @endif

    @if ($editing)
        <x-modal
            name="field-report-column-modal"
            :title="$editingColumnIndex !== null ? 'Editar columna' : 'Agregar columna'"
            max-width="4xl"
        >
            <form wire:submit="saveColumn" class="space-y-6" novalidate>
                <x-input
                    name="columnLabel"
                    label="Título de la columna"
                    placeholder="Ej. Lotes"
                    wire:model="columnLabel"
                    required
                />

                <div class="space-y-6">
                    <fieldset>
                        <div class="mb-3">
                            <legend class="text-sm font-semibold text-text">Datos del registro</legend>
                            <p class="mt-1 text-xs leading-relaxed text-text/55">
                                Incluye únicamente los datos generales que necesitas mostrar.
                            </p>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach ($recordSources as $sourceId => $source)
                                <label class="flex cursor-pointer items-start gap-3 rounded-2xl border border-border bg-background/45 p-3.5 transition hover:border-primary/30 hover:bg-surface">
                                    <input
                                        type="checkbox"
                                        value="{{ $sourceId }}"
                                        wire:model="columnSourceIds"
                                        class="mt-0.5 h-4 w-4 shrink-0 rounded border-border accent-primary focus:ring-2 focus:ring-primary/30"
                                    >
                                    <span class="min-w-0">
                                        <span class="block text-sm font-semibold leading-snug text-text">{{ $source['label'] }}</span>
                                        <span class="mt-1 block text-xs leading-relaxed text-text/50">{{ $source['description'] }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>

                    <fieldset>
                        <div class="mb-3">
                            <legend class="text-sm font-semibold text-text">Pantallas del formulario</legend>
                            <p class="mt-1 text-xs leading-relaxed text-text/55">
                                Una columna puede consolidar varias respuestas. Se conservarán los valores de la versión exacta del registro.
                            </p>
                        </div>

                        @if ($screens === [])
                            <x-alert variant="warning" title="No hay pantallas disponibles">
                                El proyecto todavía no tiene preguntas configuradas o publicadas para seleccionar.
                            </x-alert>
                        @else
                            <div class="grid max-h-[45vh] gap-3 overflow-y-auto pr-1 sm:grid-cols-2 lg:grid-cols-3">
                                @foreach ($screens as $screen)
                                    <label
                                        wire:key="modal-column-screen-{{ $screen['id'] }}"
                                        class="flex cursor-pointer items-start gap-3 rounded-2xl border border-border bg-background/45 p-3.5 transition hover:border-primary/30 hover:bg-surface"
                                    >
                                        <input
                                            type="checkbox"
                                            value="{{ $screen['id'] }}"
                                            wire:model="columnSourceIds"
                                            class="mt-0.5 h-4 w-4 shrink-0 rounded border-border accent-primary focus:ring-2 focus:ring-primary/30"
                                        >
                                        <span class="min-w-0">
                                            <span class="block text-sm font-semibold leading-snug text-text">{{ $screen['title'] }}</span>
                                            <span class="mt-1 block text-xs text-text/50">
                                                {{ $screen['type_label'] }}
                                                @if ($screen['versions'] !== [])
                                                    · v{{ implode(', v', $screen['versions']) }}
                                                @endif
                                                @if ($screen['is_current'])
                                                    · Formulario actual
                                                @endif
                                            </span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        @endif
                    </fieldset>

                    @error('columnSourceIds')
                        <p class="text-sm text-danger">{{ $message }}</p>
                    @enderror
                    @error('columnSourceIds.*')
                        <p class="text-sm text-danger">{{ $message }}</p>
                    @enderror
                </div>
            </form>

            <x-slot:footer>
                <x-button type="button" variant="secondary" wire:click="closeColumnModal">
                    Cancelar
                </x-button>
                <x-button type="button" wire:click="saveColumn" wire:loading.attr="disabled" wire:target="saveColumn">
                    <span wire:loading.remove wire:target="saveColumn">Guardar columna</span>
                    <span wire:loading wire:target="saveColumn">Guardando...</span>
                </x-button>
            </x-slot:footer>
        </x-modal>
    @endif
</div>
