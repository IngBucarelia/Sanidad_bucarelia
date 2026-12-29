<div class="space-y-6">
    @if ($feedbackMessage !== '')
        <x-alert
            wire:key="project-devices-feedback-{{ $feedbackKey }}"
            :variant="$feedbackType === 'error' ? 'danger' : 'success'"
            title="Celulares"
            dismissible
        >
            {{ $feedbackMessage }}
        </x-alert>
    @endif

    <div class="flex flex-col gap-4 rounded-3xl border border-primary/20 bg-primary/5 p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
        <div>
            <h3 class="text-lg font-semibold text-text">Conectar un celular</h3>
            <p class="mt-1 max-w-2xl text-sm leading-relaxed text-text/65">
                Genera un QR o código de un solo uso, válido durante 15 minutos, para agregar
                <strong class="text-text">{{ $project->name }}</strong> al celular.
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($activationId !== null)
                <x-button variant="secondary" wire:click="reopenActivation">
                    Ver código vigente
                </x-button>
            @endif
            <x-button
                wire:click="connectDevice"
                wire:loading.attr="disabled"
                wire:target="connectDevice"
                :disabled="! $canConnect"
            >
                <span wire:loading.remove wire:target="connectDevice">Conectar celulares</span>
                <span wire:loading wire:target="connectDevice">Generando...</span>
            </x-button>
        </div>
    </div>

    @unless ($canConnect)
        <x-alert variant="warning" title="Proyecto no disponible">
            Publica el formulario y asegúrate de que el proyecto no esté archivado antes de conectar celulares.
        </x-alert>
    @endunless

    <section class="overflow-hidden rounded-3xl border border-border bg-surface">
        <div class="border-b border-border px-5 py-4 sm:px-6">
            <h3 class="font-semibold text-text">Celulares conectados</h3>
            <p class="mt-0.5 text-xs text-text/55">{{ $activeDeviceCount }} activo(s) de {{ $devices->count() }}.</p>
        </div>

        @if ($devices->isEmpty())
            <div class="px-6 py-12 text-center">
                <p class="text-sm font-semibold text-text">Todavía no hay celulares conectados</p>
                <p class="mt-1 text-sm text-text/60">Usa «Conectar celulares» para generar el primer acceso.</p>
            </div>
        @else
            <ul class="divide-y divide-border">
                @foreach ($devices as $device)
                    <li wire:key="project-device-{{ $device->id }}" class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                        <div class="min-w-0">
                            @if ($editingDeviceId === $device->id)
                                <form wire:submit="updateDeviceName" class="max-w-md space-y-2">
                                    <label for="device-name-{{ $device->id }}" class="block text-xs font-semibold text-text">
                                        Nombre del celular
                                    </label>
                                    <input
                                        id="device-name-{{ $device->id }}"
                                        type="text"
                                        wire:model="editingDeviceName"
                                        maxlength="120"
                                        class="w-full rounded-xl border border-border bg-background/50 px-3 py-2 text-sm font-semibold text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                                        autofocus
                                    />
                                    @error('editingDeviceName')
                                        <p class="text-xs font-medium text-danger">{{ $message }}</p>
                                    @enderror
                                    <div class="flex flex-wrap gap-2">
                                        <x-button type="submit" size="sm">Guardar nombre</x-button>
                                        <x-button type="button" variant="secondary" size="sm" wire:click="cancelDeviceNameEdit">
                                            Cancelar
                                        </x-button>
                                    </div>
                                </form>
                            @else
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="break-words text-sm font-semibold text-text">{{ $device->name }}</p>
                                    @if ($device->deactivated_at || $device->pivot->deactivated_at)
                                        <x-badge variant="neutral">Sin acceso a este proyecto</x-badge>
                                    @else
                                        <x-badge variant="accent">Activo</x-badge>
                                    @endif
                                </div>
                                <p class="mt-1 text-xs text-text/60">
                                    Identificador:
                                    <span class="font-mono font-semibold text-text/75">{{ strtoupper(substr($device->installation_id, 0, 8)) }}</span>
                                    · Conectado:
                                    {{ $device->pivot->activated_at->locale('es')->translatedFormat('d M Y, H:i') }}
                                </p>
                                <p class="mt-0.5 text-xs text-text/55">
                                    Última conexión:
                                    {{ $device->pivot->last_seen_at?->locale('es')->translatedFormat('d M Y, H:i') ?? 'Aún sin conexión' }}
                                    @if ($device->app_version)
                                        · App {{ $device->app_version }}
                                    @endif
                                </p>
                            @endif
                        </div>

                        @unless ($editingDeviceId === $device->id)
                            <div class="flex flex-wrap items-center gap-2 sm:justify-end">
                                <x-button variant="secondary" size="sm" wire:click="editDeviceName({{ $device->id }})">
                                    Cambiar nombre
                                </x-button>
                                @if (! $device->deactivated_at && ! $device->pivot->deactivated_at)
                                    <x-button
                                        variant="danger"
                                        size="sm"
                                        wire:click="deactivateDevice({{ $device->pivot->id }})"
                                        wire:confirm="¿Quitar este proyecto del celular? Podrá conservar otros proyectos y su cola local."
                                    >
                                        Quitar proyecto
                                    </x-button>
                                @else
                                    <p class="text-xs text-text/50">
                                        Sin acceso al proyecto
                                    </p>
                                @endif
                            </div>
                        @endunless
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <x-modal name="device-activation-modal" title="Conectar un celular" max-width="lg">
        @if ($activationId !== null)
            <div
                x-data="projectActivationQr(@js($activationUrl))"
                x-on:open-modal.window="if ($event.detail === 'device-activation-modal' || $event.detail?.[0] === 'device-activation-modal') render()"
                class="space-y-5 text-center"
            >
                <p class="text-sm leading-relaxed text-text/65">
                    Escanea el QR desde la app o escribe este código:
                </p>
                <div class="rounded-2xl border-2 border-primary/20 bg-background/50 p-4">
                    <p class="font-mono text-3xl font-bold tracking-[0.24em] text-primary">{{ $activationCode }}</p>
                </div>
                <div class="mx-auto flex w-fit rounded-3xl border border-border bg-white p-3">
                    <canvas x-ref="canvas" aria-label="Código QR de activación"></canvas>
                </div>
                <div class="rounded-2xl border border-primary/20 bg-primary/5 p-4 text-left">
                    <p class="text-sm font-semibold text-text">Si el celular todavía no tiene la app</p>
                    <ol class="mt-2 space-y-2 text-xs leading-relaxed text-text/65">
                        <li>
                            1. Abre
                            <a href="{{ route('pwa.index') }}" class="font-semibold text-primary underline" target="_blank" rel="noopener">
                                {{ route('pwa.index') }}
                            </a>
                            en Chrome o Safari.
                        </li>
                        <li>2. Android: menú del navegador → «Instalar aplicación» o «Agregar a pantalla principal».</li>
                        <li>3. iPhone: Safari → Compartir → «Agregar a pantalla de inicio».</li>
                        <li>4. Abre la app instalada y escribe el código que aparece arriba.</li>
                    </ol>
                </div>
                <p class="text-xs leading-relaxed text-text/55">
                    Vence el {{ \Illuminate\Support\Carbon::parse($activationExpiresAt)->locale('es')->translatedFormat('d M Y, H:i') }}.
                    Máximo 10 intentos. En iPhone, instala primero la app y ábrela desde la pantalla de inicio.
                </p>
                <p x-show="error" x-text="error" class="text-sm text-danger"></p>
            </div>
        @endif

        <x-slot:footer>
            @if ($activationId !== null)
                <x-button variant="danger" wire:click="revokeActivation({{ $activationId }})">
                    Revocar código
                </x-button>
            @endif
            <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'device-activation-modal')">
                Cerrar
            </x-button>
        </x-slot:footer>
    </x-modal>
</div>
