<div class="space-y-6">
    <!-- Filters & Exports bar -->
    <div class="rounded-2xl border border-border bg-background/40 p-4 sm:p-5">
        <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h3 class="text-sm font-semibold text-text">Filtros de consulta</h3>
                <p class="mt-0.5 text-xs text-text/55">
                    Los filtros aplican simultáneamente al mapa, la tabla y las exportaciones.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if ($hasFilters)
                    <button
                        type="button"
                        wire:click="clearFilters"
                        class="rounded-full px-3 py-1.5 text-xs font-semibold text-primary transition hover:bg-primary/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
                    >
                        Limpiar filtros
                    </button>
                @endif

                @if ($canExport)
                    <x-button
                        href="{{ route('projects.records.export', array_merge(['project' => $project->id, 'format' => 'csv'], $exportQuery)) }}"
                        variant="secondary"
                        size="sm"
                    >
                        CSV (Excel)
                    </x-button>
                    <x-button
                        href="{{ route('projects.records.export', array_merge(['project' => $project->id, 'format' => 'geojson'], $exportQuery)) }}"
                        variant="secondary"
                        size="sm"
                    >
                        GeoJSON
                    </x-button>
                    <x-button
                        href="{{ route('projects.records.export', array_merge(['project' => $project->id, 'format' => 'kml'], $exportQuery)) }}"
                        variant="secondary"
                        size="sm"
                    >
                        KML
                    </x-button>
                @endif
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7">
            <div>
                <label for="filter-date-from" class="mb-1.5 block text-xs font-semibold text-text/75">Desde</label>
                <input
                    id="filter-date-from"
                    type="date"
                    wire:model.live="dateFrom"
                    class="w-full rounded-xl border border-border bg-surface px-3 py-2 text-sm text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                >
            </div>

            <div>
                <label for="filter-date-to" class="mb-1.5 block text-xs font-semibold text-text/75">Hasta</label>
                <input
                    id="filter-date-to"
                    type="date"
                    wire:model.live="dateTo"
                    class="w-full rounded-xl border border-border bg-surface px-3 py-2 text-sm text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                >
            </div>

            <div>
                <label for="filter-collector" class="mb-1.5 block text-xs font-semibold text-text/75">Usuario histórico</label>
                <select
                    id="filter-collector"
                    wire:model.live="collectorId"
                    class="w-full rounded-xl border border-border bg-surface px-3 py-2 text-sm text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                >
                    <option value="">Todos</option>
                    @foreach ($collectors as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="filter-worker" class="mb-1.5 block text-xs font-semibold text-text/75">Trabajador</label>
                <select
                    id="filter-worker"
                    wire:model.live="workerDocument"
                    class="w-full rounded-xl border border-border bg-surface px-3 py-2 text-sm text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                >
                    <option value="">Todos</option>
                    @foreach ($workers as $document => $label)
                        <option value="{{ $document }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="filter-device" class="mb-1.5 block text-xs font-semibold text-text/75">Dispositivo</label>
                <select
                    id="filter-device"
                    wire:model.live="deviceId"
                    class="w-full rounded-xl border border-border bg-surface px-3 py-2 text-sm text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                >
                    <option value="">Todos</option>
                    @foreach ($devices as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="filter-choice-screen" class="mb-1.5 block text-xs font-semibold text-text/75">Pregunta de selección</label>
                <select
                    id="filter-choice-screen"
                    wire:model.live="choiceScreenId"
                    class="w-full rounded-xl border border-border bg-surface px-3 py-2 text-sm text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                >
                    <option value="">Sin filtro</option>
                    @foreach ($choiceScreenOptions as $id => $title)
                        <option value="{{ $id }}">{{ $title }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="filter-choice-option" class="mb-1.5 block text-xs font-semibold text-text/75">Opción</label>
                <select
                    id="filter-choice-option"
                    wire:model.live="choiceOptionKey"
                    @disabled($choiceScreenId === '')
                    class="w-full rounded-xl border border-border bg-surface px-3 py-2 text-sm text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20 disabled:bg-background disabled:text-text/45"
                >
                    <option value="">Todas</option>
                    @foreach ($selectedScreenChoices as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>

    <!-- Leaflet Map -->
    <div class="overflow-hidden rounded-2xl border border-border bg-surface shadow-soft-sm">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border px-4 py-3 sm:px-5">
            <div>
                <h3 class="text-sm font-semibold text-text">Mapa de registros</h3>
                <p class="text-xs text-text/55">
                    {{ count($mapPoints) }} registros con coordenadas. Usa “Ver en mapa” para localizar cada uno.
                </p>
            </div>
        </div>

        <div
            wire:ignore
            x-data="projectRecordsMap(@js($mapPoints))"
            x-on:project-records-map-updated.window="updatePoints($event.detail.points || [])"
            x-on:focus-record-on-map.window="focusPoint($event.detail.id)"
            x-on:open-record-detail-from-map.window="$wire.openRecordDetail($event.detail.id)"
            class="relative"
        >
            <div x-ref="mapContainer" class="z-0 h-[360px] w-full bg-background/60 sm:h-[420px]"></div>

            <div
                x-show="pointCount === 0"
                x-cloak
                class="pointer-events-none absolute inset-0 flex items-center justify-center bg-surface/75 backdrop-blur-[1px]"
            >
                <p class="rounded-full border border-border bg-surface px-4 py-2 text-sm font-medium text-text/70 shadow-soft-sm">
                    No hay registros con ubicación GPS para mostrar con los filtros actuales.
                </p>
            </div>
        </div>
    </div>

    <!-- Paginated Records Table -->
    <div class="overflow-hidden rounded-2xl border border-border bg-surface">
        @if ($records->isEmpty())
            <div class="px-6 py-12 text-center">
                <h3 class="text-base font-semibold text-text">Sin registros para mostrar</h3>
                <p class="mx-auto mt-1 max-w-md text-sm text-text/60">
                    {{ $hasFilters ? 'No se encontraron registros que coincidan con los filtros seleccionados.' : 'Todavía no se han sincronizado registros para este proyecto.' }}
                </p>
            </div>
        @else
            <div class="hidden overflow-x-auto md:block">
                <table class="min-w-full divide-y divide-border text-left text-sm">
                    <thead class="bg-background/60">
                        <tr>
                            <th scope="col" class="px-5 py-3 text-xs font-semibold uppercase tracking-wide text-text/60">Fecha captura</th>
                            <th scope="col" class="px-5 py-3 text-xs font-semibold uppercase tracking-wide text-text/60">Trabajador</th>
                            <th scope="col" class="px-5 py-3 text-xs font-semibold uppercase tracking-wide text-text/60">Dispositivo</th>
                            <th scope="col" class="px-5 py-3 text-xs font-semibold uppercase tracking-wide text-text/60">Versión</th>
                            <th scope="col" class="px-5 py-3 text-xs font-semibold uppercase tracking-wide text-text/60">GPS</th>
                            <th scope="col" class="px-5 py-3 text-xs font-semibold uppercase tracking-wide text-text/60">Fotos</th>
                            <th scope="col" class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wide text-text/60">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border bg-surface">
                        @foreach ($records as $record)
                            @php
                                $hasGpsCoordinates = $record->gps_latitude !== null && $record->gps_longitude !== null;
                                $gpsVariant = ! $hasGpsCoordinates ? 'neutral' : match ($record->gps_flag) {
                                    'ok' => 'accent',
                                    'low_accuracy' => 'warning',
                                    default => 'neutral',
                                };
                                $gpsText = ! $hasGpsCoordinates ? 'Sin GPS' : match ($record->gps_flag) {
                                    'ok' => $record->gps_accuracy !== null ? "±{$record->gps_accuracy} m" : 'OK',
                                    'low_accuracy' => $record->gps_accuracy !== null ? "Baja (±{$record->gps_accuracy} m)" : 'Baja',
                                    default => 'Sin GPS',
                                };
                            @endphp
                            <tr wire:key="record-row-{{ $record->id }}" class="transition hover:bg-background/40">
                                <td class="whitespace-nowrap px-5 py-3.5 font-medium text-text">
                                    {{ $record->captured_at?->locale('es')->translatedFormat('d M Y, H:i') ?? '—' }}
                                </td>
                                <td class="px-5 py-3.5 text-text/80">
                                    @if ($record->worker_name)
                                        <span class="font-semibold text-text">{{ $record->worker_name }}</span>
                                        <span class="block font-mono text-xs text-text/55">{{ $record->worker_document }}</span>
                                    @else
                                        {{ $record->user?->name ?? 'Usuario histórico no disponible' }}
                                    @endif
                                    @if ($record->needs_review)
                                        <span class="mt-1 block"><x-badge variant="warning">Por revisar</x-badge></span>
                                    @endif
                                </td>
                                <td class="px-5 py-3.5 text-text/75">
                                    {{ $record->device?->name ?? ($record->user ? 'Usuario / API anterior' : '—') }}
                                </td>
                                <td class="whitespace-nowrap px-5 py-3.5">
                                    <x-badge variant="neutral">v{{ $record->version_number }}</x-badge>
                                </td>
                                <td class="whitespace-nowrap px-5 py-3.5">
                                    <x-badge :variant="$gpsVariant">{{ $gpsText }}</x-badge>
                                    @if ($hasGpsCoordinates)
                                        <span class="mt-1 block font-mono text-[10px] text-text/50">
                                            {{ number_format($record->gps_latitude, 6) }},
                                            {{ number_format($record->gps_longitude, 6) }}
                                        </span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-text/75">
                                    {{ $record->photos_count }}
                                </td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-right">
                                    <div class="flex justify-end gap-2">
                                        @if ($hasGpsCoordinates)
                                            <x-button
                                                variant="secondary"
                                                size="sm"
                                                x-on:click="$dispatch('focus-record-on-map', { id: {{ $record->id }} })"
                                            >
                                                Ver en mapa
                                            </x-button>
                                        @endif
                                        <x-button
                                            variant="secondary"
                                            size="sm"
                                            wire:click="openRecordDetail({{ $record->id }})"
                                        >
                                            Ver detalle
                                        </x-button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <ul class="divide-y divide-border md:hidden">
                @foreach ($records as $record)
                    <li wire:key="record-card-{{ $record->id }}" class="space-y-2.5 p-4">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="text-sm font-semibold text-text">
                                    {{ $record->worker_name ?: ($record->user?->name ?? 'Usuario histórico no disponible') }}
                                </p>
                                @if ($record->worker_document)
                                    <p class="font-mono text-xs text-text/55">{{ $record->worker_document }}</p>
                                @endif
                                <p class="text-xs text-text/60">
                                    {{ $record->captured_at?->locale('es')->translatedFormat('d M Y, H:i') ?? '—' }}
                                </p>
                            </div>
                            <x-badge variant="neutral">v{{ $record->version_number }}</x-badge>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs text-text/65">
                                {{ $record->device?->name ?? 'Usuario histórico' }} · {{ $record->photos_count }} foto(s) ·
                                {{ $record->gps_latitude === null || $record->gps_longitude === null ? 'Sin GPS' : ($record->gps_flag === 'ok' ? "GPS ±{$record->gps_accuracy} m" : ($record->gps_flag === 'low_accuracy' ? 'GPS precisión baja' : 'Sin GPS')) }}
                            </span>
                            <div class="flex shrink-0 gap-2">
                                @if ($record->gps_latitude !== null && $record->gps_longitude !== null)
                                    <x-button
                                        variant="secondary"
                                        size="sm"
                                        x-on:click="$dispatch('focus-record-on-map', { id: {{ $record->id }} })"
                                    >
                                        Ver en mapa
                                    </x-button>
                                @endif
                                <x-button variant="secondary" size="sm" wire:click="openRecordDetail({{ $record->id }})">
                                    Ver detalle
                                </x-button>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>

            <div class="border-t border-border px-4 py-3 sm:px-6">
                {{ $records->links() }}
            </div>
        @endif
    </div>

    <!-- Record detail modal -->
    <x-modal name="record-detail-modal" title="Detalle del registro" max-width="2xl">
        @if ($selectedRecord)
            <div class="space-y-5">
                <dl class="grid gap-3 rounded-2xl border border-border bg-background/40 p-4 text-xs sm:grid-cols-2">
                    <div>
                        <dt class="font-medium uppercase tracking-wide text-text/50">UUID</dt>
                        <dd class="mt-1 break-all font-mono font-semibold text-text">{{ $selectedRecord->uuid }}</dd>
                    </div>
                    <div>
                        <dt class="font-medium uppercase tracking-wide text-text/50">Trabajador</dt>
                        <dd class="mt-1 font-semibold text-text">{{ $selectedRecord->worker_name ?: 'Registro de usuario histórico' }}</dd>
                        @if ($selectedRecord->worker_document)
                            <dd class="font-mono text-xs text-text/55">{{ $selectedRecord->worker_document }}</dd>
                        @endif
                        @if ($selectedRecord->needs_review)
                            <dd class="mt-1"><x-badge variant="warning">Por revisar</x-badge></dd>
                        @endif
                    </div>
                    <div>
                        <dt class="font-medium uppercase tracking-wide text-text/50">Dispositivo</dt>
                        <dd class="mt-1 font-semibold text-text">{{ $selectedRecord->device?->name ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="font-medium uppercase tracking-wide text-text/50">Usuario histórico</dt>
                        <dd class="mt-1 font-semibold text-text">{{ $selectedRecord->user?->name ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="font-medium uppercase tracking-wide text-text/50">Versión del formulario</dt>
                        <dd class="mt-1 font-semibold text-text">v{{ $selectedRecord->version_number }}</dd>
                    </div>
                    <div>
                        <dt class="font-medium uppercase tracking-wide text-text/50">Precisión GPS</dt>
                        <dd class="mt-1 font-semibold text-text">
                            @if ($selectedRecord->gps_latitude !== null && $selectedRecord->gps_longitude !== null)
                                {{ number_format($selectedRecord->gps_latitude, 6) }}, {{ number_format($selectedRecord->gps_longitude, 6) }}
                                @if ($selectedRecord->gps_accuracy !== null)
                                    (±{{ $selectedRecord->gps_accuracy }} m)
                                @endif
                            @else
                                Sin GPS
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="font-medium uppercase tracking-wide text-text/50">Fecha de captura</dt>
                        <dd class="mt-1 font-semibold text-text">
                            {{ $selectedRecord->captured_at?->locale('es')->translatedFormat('d M Y, H:i:s') ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="font-medium uppercase tracking-wide text-text/50">Fecha de sincronización</dt>
                        <dd class="mt-1 font-semibold text-text">
                            {{ $selectedRecord->synced_at?->locale('es')->translatedFormat('d M Y, H:i:s') ?? '—' }}
                        </dd>
                    </div>
                </dl>

                <div class="space-y-2.5">
                    <h4 class="text-sm font-semibold text-text">Respuestas</h4>
                    @forelse ($selectedAnswers as $answer)
                        <div class="rounded-xl border border-border bg-surface p-3.5">
                            <p class="text-xs font-medium text-text/55">{{ $answer['label'] }}</p>
                            <p class="mt-1 text-sm font-semibold text-text">{{ $answer['value'] }}</p>
                        </div>
                    @empty
                        <p class="text-sm text-text/60">Sin respuestas registradas.</p>
                    @endforelse
                </div>

                @if ($selectedPhotos->isNotEmpty())
                    <div class="space-y-2.5">
                        <h4 class="text-sm font-semibold text-text">Fotos ({{ $selectedPhotos->count() }})</h4>
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                            @foreach ($selectedPhotos as $photo)
                                <a
                                    href="{{ route('projects.records.photo', ['project' => $project->id, 'record' => $selectedRecord->id, 'photo' => $photo->id]) }}"
                                    target="_blank"
                                    rel="noopener"
                                    class="group overflow-hidden rounded-xl border border-border bg-background/40 transition hover:border-primary"
                                >
                                    <img
                                        src="{{ route('projects.records.photo', ['project' => $project->id, 'record' => $selectedRecord->id, 'photo' => $photo->id]) }}"
                                        alt="Foto del registro"
                                        loading="lazy"
                                        class="h-32 w-full object-cover transition group-hover:scale-[1.02]"
                                    >
                                    <span class="block px-2.5 py-1.5 text-[11px] font-medium text-text/65">
                                        {{ number_format($photo->size / 1024, 1) }} KB
                                    </span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        @endif

        <x-slot:footer>
            <x-button variant="secondary" wire:click="closeRecordDetail">
                Cerrar
            </x-button>
        </x-slot:footer>
    </x-modal>
</div>
