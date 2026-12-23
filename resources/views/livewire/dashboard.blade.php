<div class="space-y-6">
    <section
        aria-labelledby="welcome-title"
        class="relative overflow-hidden rounded-3xl border border-border bg-linear-to-br from-sidebar via-primary to-primary-light p-6 text-white shadow-soft sm:p-8"
    >
        <div class="pointer-events-none absolute -right-14 -top-14 h-52 w-52 rounded-full bg-accent/15 blur-2xl" aria-hidden="true"></div>

        <div class="relative flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
            <div class="max-w-2xl">
                <x-badge variant="accent">Panel general</x-badge>

                <h2 id="welcome-title" class="mt-4 text-2xl font-bold tracking-tight sm:text-3xl">
                    {{ $greeting }}, {{ $firstName }}
                </h2>

                <p class="mt-2 text-sm leading-relaxed text-white/80 sm:text-base">
                    Este es tu espacio de trabajo para consultar y gestionar la información de campo de Sanidad Bucarelia.
                </p>
            </div>

            <div class="inline-flex items-center gap-2.5 self-start rounded-full bg-white/10 px-4 py-2 text-sm font-medium text-white ring-1 ring-white/15 lg:self-auto">
                <svg class="h-4 w-4 shrink-0 text-accent" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
                </svg>
                <span>{{ $formattedDate }}</span>
            </div>
        </div>
    </section>

    @if ($canViewRecords)
        <section aria-labelledby="records-stats-title" class="space-y-4">
            <div>
                <h2 id="records-stats-title" class="text-lg font-semibold text-text">Indicadores de registros</h2>
                <p class="mt-1 text-sm text-text/60">Actividad de captura en los proyectos visibles para tu usuario.</p>
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <x-card padding="p-5">
                    <p class="text-sm font-medium text-text/65">Registros de hoy</p>
                    <p class="mt-3 text-3xl font-bold tracking-tight text-primary">{{ $recordStats['today'] }}</p>
                    <p class="mt-2 text-xs text-text/55">Capturados en la fecha actual.</p>
                </x-card>

                <x-card padding="p-5">
                    <p class="text-sm font-medium text-text/65">Registros de la semana</p>
                    <p class="mt-3 text-3xl font-bold tracking-tight text-primary">{{ $recordStats['week'] }}</p>
                    <p class="mt-2 text-xs text-text/55">Desde el inicio de esta semana.</p>
                </x-card>

                <x-card padding="p-5">
                    <p class="text-sm font-medium text-text/65">Total de registros</p>
                    <p class="mt-3 text-3xl font-bold tracking-tight text-text">{{ $recordStats['total'] }}</p>
                    <p class="mt-2 text-xs text-text/55">Acumulado en proyectos visibles.</p>
                </x-card>
            </div>

            @if ($recordsByProject->isNotEmpty())
                @php
                    $maxProjectRecords = max(1, (int) $recordsByProject->max('records_count'));
                @endphp
                <x-card padding="p-5 sm:p-6">
                    <h3 class="text-sm font-semibold text-text">Registros por proyecto</h3>
                    <div class="mt-4 space-y-3.5">
                        @foreach ($recordsByProject as $item)
                            @php
                                $pct = round(($item->records_count / $maxProjectRecords) * 100);
                            @endphp
                            <div class="space-y-1.5">
                                <div class="flex items-center justify-between gap-3 text-sm">
                                    <a
                                        href="{{ route('projects.show', ['project' => $item->id, 'tab' => 'data']) }}"
                                        wire:navigate
                                        class="truncate font-medium text-text transition hover:text-primary"
                                    >
                                        {{ $item->name }}
                                    </a>
                                    <span class="shrink-0 font-bold text-primary">{{ $item->records_count }}</span>
                                </div>
                                <div class="h-2 overflow-hidden rounded-full bg-background">
                                    <div
                                        class="h-full rounded-full bg-primary transition-[width]"
                                        style="width: {{ $pct }}%"
                                    ></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </x-card>
            @endif
        </section>
    @endif

    <section aria-labelledby="summary-title">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 id="summary-title" class="text-lg font-semibold text-text">Resumen de proyectos</h2>
                <p class="mt-1 text-sm text-text/60">Conteos reales de los proyectos visibles para tu usuario.</p>
            </div>

            @if ($canViewProjects)
                <x-button href="{{ route('projects.index') }}" wire:navigate variant="secondary" size="sm">
                    Ver proyectos
                </x-button>
            @else
                <x-badge variant="neutral">Resumen</x-badge>
            @endif
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @php
                $summaryCards = [
                    [
                        'title' => 'Proyectos visibles',
                        'description' => 'Proyectos a los que tienes acceso.',
                        'value' => $projectCounts['total'],
                        'icon' => 'folder',
                    ],
                    [
                        'title' => 'Proyectos activos',
                        'description' => 'Proyectos visibles en estado activo.',
                        'value' => $projectCounts['active'],
                        'icon' => 'leaf',
                    ],
                    [
                        'title' => 'Borradores',
                        'description' => 'Proyectos visibles en borrador.',
                        'value' => $projectCounts['draft'],
                        'icon' => 'clipboard',
                    ],
                    [
                        'title' => 'Proyectos archivados',
                        'description' => 'Proyectos visibles archivados.',
                        'value' => $projectCounts['archived'],
                        'icon' => 'shield',
                    ],
                ];
            @endphp

            @foreach ($summaryCards as $summaryCard)
                <x-card padding="p-5">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-text/65">{{ $summaryCard['title'] }}</p>
                            <p class="mt-3 text-3xl font-bold tracking-tight text-text">{{ $summaryCard['value'] }}</p>
                        </div>

                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-background text-primary" aria-hidden="true">
                            <x-project-icon :name="$summaryCard['icon']" class="h-5 w-5" />
                        </span>
                    </div>

                    <p class="mt-3 text-xs leading-relaxed text-text/55">{{ $summaryCard['description'] }}</p>
                </x-card>
            @endforeach
        </div>
    </section>
</div>
