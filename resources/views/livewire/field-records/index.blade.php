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
                Crea reportes por proyecto y agrupa en una misma columna la información de una o varias pantallas del formulario.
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
                            Cada columna puede consolidar las respuestas de una o varias pantallas. El orden definido aquí será el orden en la tabla.
                        </p>
                    </div>
                    <x-button type="button" variant="secondary" wire:click="addColumn">
                        Agregar columna
                    </x-button>
                </div>

                @if ($screens === [])
                    <x-alert variant="warning" title="No hay pantallas disponibles">
                        El proyecto todavía no tiene preguntas configuradas o publicadas que se puedan agregar al reporte.
                    </x-alert>
                @endif

                @foreach ($columns as $columnIndex => $column)
                    <x-card wire:key="field-report-column-{{ $columnIndex }}" padding="p-5 sm:p-6">
                        <div class="flex flex-col gap-4 lg:flex-row lg:items-start">
                            <div class="flex items-center gap-2 lg:flex-col">
                                <span class="flex h-9 w-9 items-center justify-center rounded-full bg-primary text-sm font-bold text-white">
                                    {{ $columnIndex + 1 }}
                                </span>
                                <button
                                    type="button"
                                    wire:click="moveColumnUp({{ $columnIndex }})"
                                    @disabled($columnIndex === 0)
                                    class="flex h-8 w-8 items-center justify-center rounded-full text-text/50 transition hover:bg-background hover:text-primary disabled:cursor-not-allowed disabled:opacity-30 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
                                    aria-label="Mover columna hacia arriba"
                                >
                                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                        <path fill-rule="evenodd" d="M10 16a.75.75 0 0 1-.75-.75V6.81L6.28 9.78a.75.75 0 0 1-1.06-1.06l4.25-4.25a.75.75 0 0 1 1.06 0l4.25 4.25a.75.75 0 1 1-1.06 1.06l-2.97-2.97v8.44A.75.75 0 0 1 10 16Z" clip-rule="evenodd" />
                                    </svg>
                                </button>
                                <button
                                    type="button"
                                    wire:click="moveColumnDown({{ $columnIndex }})"
                                    @disabled($columnIndex === count($columns) - 1)
                                    class="flex h-8 w-8 items-center justify-center rounded-full text-text/50 transition hover:bg-background hover:text-primary disabled:cursor-not-allowed disabled:opacity-30 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
                                    aria-label="Mover columna hacia abajo"
                                >
                                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                        <path fill-rule="evenodd" d="M10 4a.75.75 0 0 1 .75.75v8.44l2.97-2.97a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0l-4.25-4.25a.75.75 0 0 1 1.06-1.06l2.97 2.97V4.75A.75.75 0 0 1 10 4Z" clip-rule="evenodd" />
                                    </svg>
                                </button>
                            </div>

                            <div class="min-w-0 flex-1 space-y-5">
                                <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_auto]">
                                    <x-input
                                        name="columns.{{ $columnIndex }}.label"
                                        label="Título de la columna"
                                        placeholder="Ej. Lotes"
                                        wire:model="columns.{{ $columnIndex }}.label"
                                        required
                                    />

                                    @if (count($columns) > 1)
                                        <button
                                            type="button"
                                            wire:click="removeColumn({{ $columnIndex }})"
                                            class="self-end rounded-full px-4 py-2.5 text-sm font-semibold text-danger transition hover:bg-danger/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-danger/30"
                                        >
                                            Quitar columna
                                        </button>
                                    @endif
                                </div>

                                <fieldset>
                                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                        <legend class="text-sm font-semibold text-text">Pantallas que alimentan la columna</legend>
                                        <span class="rounded-full bg-primary/10 px-2.5 py-1 text-xs font-semibold text-primary">
                                            {{ count($column['screen_ids'] ?? []) }} seleccionadas
                                        </span>
                                    </div>

                                    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                                        @foreach ($screens as $screen)
                                            <label
                                                wire:key="column-{{ $columnIndex }}-screen-{{ $screen['id'] }}"
                                                class="flex cursor-pointer items-start gap-3 rounded-2xl border border-border bg-background/45 p-3.5 transition hover:border-primary/30 hover:bg-surface"
                                            >
                                                <input
                                                    type="checkbox"
                                                    value="{{ $screen['id'] }}"
                                                    wire:model="columns.{{ $columnIndex }}.screen_ids"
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

                                    @error("columns.{$columnIndex}.screen_ids")
                                        <p class="mt-2 text-sm text-danger">{{ $message }}</p>
                                    @enderror
                                    @error("columns.{$columnIndex}.screen_ids.*")
                                        <p class="mt-2 text-sm text-danger">{{ $message }}</p>
                                    @enderror
                                </fieldset>
                            </div>
                        </div>
                    </x-card>
                @endforeach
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
                Crea el primer reporte, define sus columnas y selecciona las pantallas que aportarán cada dato.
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
                                href="{{ route('field-reports.export', array_filter([
                                    'fieldReport' => $selectedReport->id,
                                    'date_from' => $dateFrom,
                                    'date_to' => $dateTo,
                                ], fn ($value) => $value !== '')) }}"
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
                <div class="flex flex-col gap-4 lg:flex-row lg:items-end">
                    <div class="grid flex-1 gap-4 sm:grid-cols-2">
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
                    </div>

                    @if ($hasDateFilters)
                        <x-button variant="secondary" wire:click="clearDateFilters">
                            Limpiar fechas
                        </x-button>
                    @endif
                </div>
            </x-card>

            @if ($reportRows->isEmpty())
                <x-card padding="px-6 py-14 text-center sm:px-8">
                    <h4 class="text-base font-semibold text-text">No hay registros para mostrar</h4>
                    <p class="mt-2 text-sm text-text/60">
                        No se encontraron registros del proyecto con los filtros seleccionados.
                    </p>
                </x-card>
            @else
                <x-card padding="p-0">
                    <div class="overflow-x-auto rounded-3xl">
                        <table class="min-w-max w-full border-collapse text-left text-sm">
                            <thead class="bg-background/80">
                                <tr class="border-b border-border">
                                    <th class="sticky left-0 z-10 min-w-40 bg-background px-4 py-3 font-semibold text-text">Fecha de captura</th>
                                    <th class="min-w-36 px-4 py-3 font-semibold text-text">Trabajador</th>
                                    <th class="min-w-32 px-4 py-3 font-semibold text-text">Cédula</th>
                                    <th class="min-w-32 px-4 py-3 font-semibold text-text">Dispositivo</th>
                                    <th class="min-w-36 px-4 py-3 font-semibold text-text">Usuario histórico</th>
                                    <th class="min-w-28 px-4 py-3 font-semibold text-text">Versión de app</th>
                                    <th class="min-w-24 px-4 py-3 font-semibold text-text">Versión</th>
                                    <th class="min-w-36 px-4 py-3 font-semibold text-text">Coordenadas</th>
                                    <th class="min-w-28 px-4 py-3 font-semibold text-text">Revisión</th>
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
                                        <td class="sticky left-0 z-10 bg-surface px-4 py-3 font-medium text-text">{{ $row['captured_at'] }}</td>
                                        <td class="px-4 py-3 text-text/75">{{ $row['worker_name'] }}</td>
                                        <td class="px-4 py-3 font-mono text-xs text-text/70">{{ $row['worker_document'] }}</td>
                                        <td class="px-4 py-3 text-text/75">{{ $row['device'] }}</td>
                                        <td class="px-4 py-3 text-text/75">{{ $row['historical_user'] }}</td>
                                        <td class="px-4 py-3 text-text/75">{{ $row['app_version'] }}</td>
                                        <td class="px-4 py-3 text-text/75">v{{ $row['version'] }}</td>
                                        <td class="px-4 py-3 font-mono text-xs text-text/65">{{ $row['gps'] }}</td>
                                        <td class="px-4 py-3">
                                            @if ($row['needs_review'])
                                                <x-badge variant="warning">Por revisar</x-badge>
                                            @else
                                                <x-badge variant="accent">Revisado</x-badge>
                                            @endif
                                        </td>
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
                </x-card>

                <div>
                    {{ $records->links() }}
                </div>
            @endif
        </section>
    @endif
</div>
