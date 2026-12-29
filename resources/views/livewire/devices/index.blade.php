<div class="space-y-6">
    @if ($feedbackMessage !== '')
        <x-alert wire:key="devices-feedback-{{ $feedbackKey }}" :variant="$feedbackType === 'error' ? 'danger' : 'success'" title="Celulares" dismissible>
            {{ $feedbackMessage }}
        </x-alert>
    @endif

    @if ($canManage)
        <section class="flex flex-col gap-4 rounded-3xl border border-primary/20 bg-primary/5 p-5 sm:flex-row sm:items-end sm:justify-between sm:p-6">
            <div class="max-w-2xl">
                <h2 class="text-lg font-semibold text-text">Conectar un celular</h2>
                <p class="mt-1 text-sm text-text/60">
                    Selecciona el primer proyecto que tendrá el celular y genera un QR de un solo uso.
                    Después podrás agregarle otros proyectos desde su ficha.
                </p>
            </div>
            <div class="flex w-full flex-col gap-2 sm:w-auto sm:min-w-80 sm:flex-row sm:items-end">
                <x-select
                    name="activationProjectId"
                    label="Proyecto"
                    :options="$connectableProjectOptions"
                    placeholder="Selecciona un proyecto"
                    :selected="$activationProjectId"
                    wire:model="activationProjectId"
                />
                <x-button
                    wire:click="connectDevice"
                    wire:loading.attr="disabled"
                    wire:target="connectDevice"
                    :disabled="$connectableProjectOptions === []"
                    class="shrink-0"
                >
                    Conectar
                </x-button>
            </div>
        </section>
    @endif

    <section class="overflow-hidden rounded-3xl border border-border bg-surface">
        <div class="flex flex-col gap-3 border-b border-border p-5 sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <div>
                <h2 class="font-semibold text-text">Celulares conectados</h2>
                <p class="mt-0.5 text-xs text-text/55">Administra cada instalación y los proyectos a los que tiene acceso.</p>
            </div>
            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="Buscar por nombre o identificador"
                aria-label="Buscar celular"
                class="min-h-[42px] w-full rounded-2xl border border-border bg-background/50 px-4 text-sm text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20 sm:max-w-xs"
            >
        </div>

        @if ($devices->isEmpty())
            <div class="p-10 text-center text-sm text-text/60">
                No hay celulares registrados. Selecciona un proyecto y pulsa Conectar para generar el primer QR.
            </div>
        @else
            <ul class="divide-y divide-border">
                @foreach ($devices as $device)
                    <li wire:key="device-{{ $device->id }}" class="flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="font-semibold text-text">{{ $device->name }}</p>
                                <x-badge :variant="$device->deactivated_at ? 'neutral' : 'accent'">
                                    {{ $device->deactivated_at ? 'Desactivado' : 'Activo' }}
                                </x-badge>
                            </div>
                            <p class="mt-1 text-xs text-text/55">
                                Identificador {{ strtoupper(substr($device->installation_id, 0, 8)) }}
                                · {{ $device->active_projects_count }} proyecto(s)
                            </p>
                            <p class="mt-1 text-xs text-text/55">
                                Última conexión:
                                {{ $device->last_seen_at?->locale('es')->translatedFormat('d M Y, H:i') ?? 'Aún sin conexión' }}
                                @if ($device->app_version) · App {{ $device->app_version }} @endif
                            </p>
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                @foreach ($device->projectAssignments->whereNull('deactivated_at') as $assignment)
                                    <x-badge variant="neutral">{{ $assignment->project?->name ?? 'Proyecto no disponible' }}</x-badge>
                                @endforeach
                            </div>
                        </div>

                        @if ($canManage)
                            <div class="flex flex-wrap gap-2">
                                <x-button variant="secondary" size="sm" wire:click="editDevice({{ $device->id }})">
                                    Editar asignaciones
                                </x-button>
                                <x-button
                                    :variant="$device->deactivated_at ? 'primary' : 'danger'"
                                    size="sm"
                                    wire:click="toggleDevice({{ $device->id }})"
                                    wire:confirm="{{ $device->deactivated_at ? '¿Activar nuevamente este celular?' : '¿Desactivar este celular en todos sus proyectos?' }}"
                                >
                                    {{ $device->deactivated_at ? 'Activar' : 'Desactivar' }}
                                </x-button>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @if ($editingDevice)
        <section class="rounded-3xl border-2 border-primary/25 bg-surface p-5 shadow-soft sm:p-6">
            <h2 class="text-lg font-semibold text-text">Asignaciones de {{ $editingDevice->name }}</h2>
            <x-input
                name="deviceName"
                label="Nombre del celular"
                wire:model="deviceName"
            />
            <div class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($projects as $project)
                    <label class="flex items-center gap-3 rounded-2xl border border-border bg-background/40 p-3 text-sm font-medium text-text">
                        <input type="checkbox" wire:model="projectIds" value="{{ $project->id }}" class="h-4 w-4 rounded border-border text-primary focus:ring-primary/30">
                        <span>{{ $project->name }}</span>
                    </label>
                @endforeach
            </div>
            <p class="mt-3 text-xs text-text/55">Las asignaciones removidas se desactivan; los registros locales y los históricos no se eliminan.</p>
            <div class="mt-5 flex flex-wrap gap-2">
                <x-button wire:click="saveDevice">Guardar cambios</x-button>
                <x-button variant="secondary" wire:click="cancelEdit">Cancelar</x-button>
            </div>
        </section>
    @endif

    <x-modal name="global-device-activation-modal" title="Conectar un celular" max-width="lg">
        @if ($activationId !== null)
            <div
                x-data="projectActivationQr(@js($activationUrl))"
                x-on:open-modal.window="if ($event.detail === 'global-device-activation-modal' || $event.detail?.[0] === 'global-device-activation-modal') render()"
                class="space-y-5 text-center"
            >
                <p class="text-sm text-text/65">Escanea el QR desde la app o escribe este código:</p>
                <div class="rounded-2xl border-2 border-primary/20 bg-background/50 p-4">
                    <p class="font-mono text-3xl font-bold tracking-[0.24em] text-primary">{{ $activationCode }}</p>
                </div>
                <div class="mx-auto flex w-fit rounded-3xl border border-border bg-white p-3">
                    <canvas x-ref="canvas" aria-label="Código QR de activación"></canvas>
                </div>
                <div class="rounded-2xl border border-primary/20 bg-primary/5 p-4 text-left">
                    <p class="text-sm font-semibold text-text">El celular debe abrir la aplicación instalada</p>
                    <p class="mt-1 text-xs leading-relaxed text-text/65">
                        El código agrega el proyecto seleccionado a esta instalación sin solicitar cédula durante la conexión.
                    </p>
                </div>
                <p class="text-xs text-text/55">
                    Vence el {{ \Illuminate\Support\Carbon::parse($activationExpiresAt)->locale('es')->translatedFormat('d M Y, H:i') }}.
                    Máximo 10 intentos.
                </p>
                <p x-show="error" x-text="error" class="text-sm text-danger"></p>
            </div>
        @endif

        <x-slot:footer>
            @if ($activationId !== null)
                <x-button variant="danger" wire:click="revokeActivation">Revocar código</x-button>
            @endif
            <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'global-device-activation-modal')">
                Cerrar
            </x-button>
        </x-slot:footer>
    </x-modal>
</div>
