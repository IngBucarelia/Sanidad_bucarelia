@assets
    @vite('resources/js/cybertracker-mdb.js')
@endassets

<div
    class="space-y-6"
    x-data="{
        isReading: false,
        handleFile(event) {
            const file = event.target.files?.[0];
            if (!file) return;

            const name = file.name || '';
            const lower = name.toLowerCase();

            if (lower.endsWith('.mdb')) {
                if (typeof window.readCyberTrackerMdb !== 'function') {
                    const loadErr = window.__cyberTrackerMdbError;
                    console.error('[CyberTracker MDB] window.readCyberTrackerMdb no está disponible.', {
                        type: typeof window.readCyberTrackerMdb,
                        loaded: Boolean(window.__cyberTrackerMdbLoaded),
                        error: loadErr || null,
                    });
                    const detail = loadErr?.message ? ` Detalle: ${loadErr.message}` : '';
                    $wire.setClientError(`No se cargó el lector de archivos .mdb. Recarga la página e inténtalo de nuevo.${detail}`);
                    event.target.value = '';
                    return;
                }

                this.isReading = true;
                window.readCyberTrackerMdb(file)
                    .then(({ screensXml, elementsXml, sourceName }) => {
                        return $wire.previewFromXml(screensXml, elementsXml, sourceName);
                    })
                    .catch((error) => {
                        console.error('[CyberTracker MDB] Error leyendo archivo .mdb:', error);
                        $wire.setClientError(error?.message || 'No se pudo leer el archivo .mdb.');
                    })
                    .finally(() => {
                        this.isReading = false;
                        event.target.value = '';
                    });
                return;
            }

            if (lower.endsWith('.ctx')) {
                this.isReading = true;
                $wire.upload(
                    'ctxFile',
                    file,
                    () => { this.isReading = false; event.target.value = ''; },
                    () => {
                        this.isReading = false;
                        event.target.value = '';
                        $wire.setClientError('No se pudo subir el archivo .ctx al servidor.');
                    }
                );
                return;
            }

            event.target.value = '';
            $wire.setClientError('Formato no compatible. Selecciona un archivo .mdb o .ctx de CyberTracker Classic.');
        }
    }"
>
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="max-w-2xl">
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

            <h2 class="mt-3 text-2xl font-bold tracking-tight text-text sm:text-3xl">Importar de CyberTracker</h2>
            <p class="mt-2 text-sm leading-relaxed text-text/65">
                Sube una base de datos <strong>.mdb</strong> o un paquete <strong>.ctx</strong> exportado desde CyberTracker Classic con <em>Export Database</em>.
                Solo se importa la estructura (pantallas, opciones y ramas), nunca registros ni recorridos GPS. El proyecto se creará como <strong>borrador</strong>.
            </p>
        </div>
    </div>

    @if ($errorMessage !== '')
        <x-alert variant="danger" title="No se pudo importar el archivo">
            {{ $errorMessage }}
        </x-alert>
    @endif

    @if ($preview === null)
        <x-card title="Seleccionar archivo de CyberTracker Classic" subtitle="Formatos admitidos: .mdb (leído en tu navegador) y .ctx (CAB MSZIP procesado en PHP)." padding="p-6 sm:p-8">
            <div class="rounded-2xl border border-dashed border-border bg-background/40 p-6 text-center sm:p-8">
                <label for="cybertracker-file-input" class="block text-sm font-semibold text-text">
                    Archivo .mdb o .ctx
                </label>
                <p id="cybertracker-file-help" class="mx-auto mt-1 max-w-lg text-xs leading-relaxed text-text/60">
                    Tamaño máximo recomendado: 50 MB para .ctx. Los archivos .mdb se procesan localmente en tu navegador y solo envían los XML de estructura (<em>Screens</em> y <em>Elements</em>).
                </p>

                <input
                    id="cybertracker-file-input"
                    name="cybertracker_file"
                    type="file"
                    accept=".mdb,.ctx"
                    aria-describedby="cybertracker-file-help"
                    x-on:change="handleFile($event)"
                    class="mx-auto mt-5 block w-full max-w-md cursor-pointer rounded-2xl border border-border bg-surface text-sm text-text file:mr-4 file:border-0 file:bg-background file:px-4 file:py-2.5 file:text-sm file:font-semibold file:text-primary hover:file:bg-accent/50 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
                >

                <p class="mt-3 text-sm font-medium text-primary" role="status" aria-live="polite" x-show="isReading" x-cloak>
                    Analizando estructura del archivo...
                </p>
            </div>

            <div class="mt-6 grid gap-3 sm:grid-cols-2">
                <div class="rounded-2xl border border-border bg-surface p-4">
                    <h3 class="text-sm font-semibold text-text">Archivos .mdb</h3>
                    <p class="mt-1 text-xs leading-relaxed text-text/60">
                        Se leen en el navegador usando <code>mdb-reader</code>. Se extraen <em>Screens</em> y <em>Elements</em> desde la tabla <code>Settings2</code>.
                    </p>
                </div>
                <div class="rounded-2xl border border-border bg-surface p-4">
                    <h3 class="text-sm font-semibold text-text">Archivos .ctx</h3>
                    <p class="mt-1 text-xs leading-relaxed text-text/60">
                        Se descomprimen en PHP (CAB MSZIP) buscando <code>Screens.xml</code> y <code>Elements.xml</code>. Usa <strong>Export Database</strong>, no <em>Export Data</em>.
                    </p>
                </div>
            </div>
        </x-card>
    @else
        @php
            $stats = $preview['stats'] ?? [];
            $warnings = $preview['warnings'] ?? [];
            $generalWarnings = array_values(array_filter(
                $warnings,
                static fn (array $warning): bool => ($warning['code'] ?? '') !== 'unsupported_control'
            ));
            $unsupportedControls = $preview['unsupported_controls'] ?? [];
            $allPreviewScreens = $preview['screens'] ?? [];
            $screens = array_values(array_filter(
                $allPreviewScreens,
                static fn (array $screen): bool => empty($screen['system_equivalent'])
            ));
        @endphp

        <div class="flex flex-wrap items-center gap-2">
            <x-badge variant="primary">{{ strtoupper($sourceFormat) }} · {{ $sourceName }}</x-badge>
            <x-badge variant="neutral">{{ $stats['screens'] ?? 0 }} pantallas</x-badge>
            <x-badge variant="neutral">{{ $stats['options'] ?? 0 }} opciones</x-badge>
            <x-badge variant="accent">{{ $stats['branches'] ?? 0 }} enlaces</x-badge>
            <x-badge variant="primary">{{ $stats['save_buttons'] ?? 0 }} botones de guardar</x-badge>
            @if (($stats['replaced_system_screens'] ?? 0) > 0)
                <x-badge variant="accent">
                    {{ $stats['replaced_system_screens'] }} pantalla(s) reemplazada(s) por Inicio/Cédula
                </x-badge>
            @endif
            @if (($stats['return_points'] ?? 0) > 0)
                <x-badge variant="neutral">{{ $stats['return_points'] }} punto(s) de retorno</x-badge>
            @endif
            @if (($stats['unsupported'] ?? 0) > 0)
                <x-badge variant="warning">{{ $stats['unsupported'] }} control(es) no soportado(s)</x-badge>
            @endif
        </div>

        @if (count($unsupportedControls) > 0)
            <x-alert variant="warning" title="Controles no soportados detectados">
                <p>Estos controles no fueron ignorados en silencio. Revisa el formulario después de crear el borrador:</p>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-xs">
                    @foreach ($unsupportedControls as $item)
                        <li>
                            <strong>{{ $item['screen'] }}</strong>: {{ $item['name'] }}
                            <span class="font-mono text-text/70">({{ $item['guid'] }})</span>
                        </li>
                    @endforeach
                </ul>
            </x-alert>
        @endif

        @if (count($generalWarnings) > 0)
            <x-alert variant="warning" title="Advertencias de interpretación ({{ count($generalWarnings) }})">
                <ul class="list-disc space-y-1 pl-5 text-xs">
                    @foreach ($generalWarnings as $warning)
                        <li>
                            <strong>{{ $warning['screen'] }}</strong>: {{ $warning['message'] }}
                        </li>
                    @endforeach
                </ul>
            </x-alert>
        @endif

        <x-card title="Vista previa de pantallas y opciones" subtitle="Verifica la estructura antes de crear el proyecto como borrador." padding="p-5 sm:p-6">
            <div class="overflow-x-auto rounded-2xl border border-border">
                <table class="min-w-full divide-y divide-border text-left text-sm">
                    <thead class="bg-background/90">
                        <tr>
                            <th scope="col" class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-text/55">#</th>
                            <th scope="col" class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-text/55">Pantalla</th>
                            <th scope="col" class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-text/55">Tipo</th>
                            <th scope="col" class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-text/55">Pantalla, opción o botón → destino</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border bg-surface">
                        @foreach ($screens as $screen)
                            <tr>
                                <td class="whitespace-nowrap px-4 py-3 text-xs font-semibold text-text/55">{{ $screen['order'] + 1 }}</td>
                                <td class="px-4 py-3 align-top">
                                    <p class="font-semibold text-text">{{ $screen['title'] }}</p>
                                    @if (! empty($screen['help_text']))
                                        <p class="mt-0.5 text-xs text-text/60">{{ \Illuminate\Support\Str::limit($screen['help_text'], 120) }}</p>
                                    @endif
                                    <div class="mt-1 flex flex-wrap gap-1">
                                        @if (($preview['start_screen_guid'] ?? null) === $screen['guid'])
                                            <x-badge variant="primary">Inicio</x-badge>
                                        @endif
                                        @if (! empty($screen['is_return_point']))
                                            <x-badge variant="accent">Punto de retorno</x-badge>
                                        @endif
                                    </div>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 align-top">
                                    <x-badge variant="neutral">{{ $screen['type_label'] }}</x-badge>
                                    @if (($screen['type'] ?? '') === \App\Models\FormScreen::TYPE_UNKNOWN)
                                        <p class="mt-1 max-w-[13rem] break-all font-mono text-[10px] leading-relaxed text-warning">
                                            {{ $screen['source_type'] ?? 'Type no disponible' }}
                                        </p>
                                        <p class="mt-0.5 max-w-[13rem] text-[10px] leading-relaxed text-text/55">
                                            {{ $screen['source_name'] ?? $screen['title'] }}
                                        </p>
                                    @endif
                                </td>
                                <td class="px-4 py-3 align-top">
                                    <ul class="space-y-1.5 text-xs">
                                        @if (! empty($screen['next_screen_guid']))
                                            <li class="rounded-xl bg-background px-2.5 py-2">
                                                <strong class="text-text">Pantalla «{{ $screen['title'] }}»</strong>
                                                → {{ $screen['next_screen_title'] ?? 'Destino sin nombre' }}
                                            </li>
                                        @endif

                                        @if (! empty($screen['options']))
                                            @foreach ($screen['options'] as $option)
                                                <li class="rounded-xl bg-background px-2.5 py-2">
                                                    <strong class="text-text">Opción «{{ $option['label'] }}»</strong>
                                                    → {{ $option['target_screen_title'] ?? 'Destino no definido' }}
                                                </li>
                                            @endforeach
                                        @endif

                                        @foreach (($screen['save_buttons'] ?? []) as $button)
                                            <li class="rounded-xl border border-primary/20 bg-primary/5 px-2.5 py-2">
                                                <strong class="text-primary">Botón «{{ $button['label'] }}»</strong>
                                                @if (! empty($button['color']))
                                                    <span class="ml-1 font-mono text-[10px] text-text/50">{{ $button['color'] }}</span>
                                                @endif
                                                → {{ $button['target_screen_title'] ?? 'Terminar' }}
                                                <span class="mt-0.5 block text-[10px] text-text/55">Guarda con GPS y conserva las respuestas.</span>
                                            </li>
                                        @endforeach

                                        @if (empty($screen['next_screen_guid']) && empty($screen['options']) && empty($screen['save_buttons']))
                                            <li class="text-text/50">Sin destino declarado.</li>
                                        @endif
                                    </ul>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>

        <x-card title="Confirmar importación como borrador" subtitle="El proyecto nunca se publica automáticamente." padding="p-5 sm:p-6">
            <form wire:submit="confirmImport" class="space-y-4" novalidate>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input
                        id="import-project-name"
                        name="projectName"
                        label="Nombre del proyecto"
                        wire:model="projectName"
                        required
                    />
                    <x-input
                        id="import-project-description"
                        name="projectDescription"
                        label="Descripción (opcional)"
                        wire:model="projectDescription"
                    />
                </div>

                <div class="flex flex-col-reverse gap-2 pt-2 sm:flex-row sm:justify-end">
                    <x-button type="button" variant="secondary" wire:click="resetImport">
                        Elegir otro archivo
                    </x-button>
                    <x-button type="submit" wire:loading.attr="disabled" wire:target="confirmImport">
                        <span wire:loading.remove wire:target="confirmImport">Crear proyecto como borrador</span>
                        <span wire:loading wire:target="confirmImport">Creando borrador...</span>
                    </x-button>
                </div>
            </form>
        </x-card>
    @endif
</div>
