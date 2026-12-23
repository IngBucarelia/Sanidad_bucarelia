<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Guía de estilos · Sanidad Bucarelia</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-background font-sans text-text antialiased">
    @php
        $colorTokens = [
            ['name' => 'sidebar', 'hex' => '#12291B', 'class' => 'bg-sidebar'],
            ['name' => 'primary', 'hex' => '#1F5C33', 'class' => 'bg-primary'],
            ['name' => 'primary-light', 'hex' => '#2E7D46', 'class' => 'bg-primary-light'],
            ['name' => 'accent', 'hex' => '#86EFAC', 'class' => 'bg-accent'],
            ['name' => 'background', 'hex' => '#EAF6EE', 'class' => 'bg-background'],
            ['name' => 'surface', 'hex' => '#FFFFFF', 'class' => 'bg-surface'],
            ['name' => 'border', 'hex' => '#D5E8DC', 'class' => 'bg-border'],
            ['name' => 'text', 'hex' => '#10261A', 'class' => 'bg-text'],
            ['name' => 'warning', 'hex' => '#F59E0B', 'class' => 'bg-warning'],
            ['name' => 'danger', 'hex' => '#8B2E25', 'class' => 'bg-danger'],
        ];
    @endphp

    <main class="mx-auto max-w-6xl space-y-8 px-4 py-8 sm:px-6 sm:py-12 lg:px-8">
        <header class="relative overflow-hidden rounded-3xl bg-linear-to-r from-primary to-primary-light px-6 py-8 text-white shadow-soft sm:px-10 sm:py-12">
            <div class="absolute -right-10 -top-10 h-44 w-44 rounded-full bg-accent/15 blur-2xl" aria-hidden="true"></div>
            <div class="relative">
                <span class="inline-flex items-center rounded-full bg-white/10 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-accent">
                    Solo entorno local
                </span>
                <h1 class="mt-4 text-3xl font-bold tracking-tight sm:text-4xl">Guía de estilos</h1>
                <p class="mt-3 max-w-2xl text-base text-white/80">
                    Tokens visuales y componentes Blade reutilizables de Sanidad Bucarelia.
                </p>
            </div>
        </header>

        <section aria-labelledby="colors-title">
            <x-card title="Paleta de colores" subtitle="Tokens definidos con @theme en resources/css/app.css">
                <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5">
                    @foreach ($colorTokens as $token)
                        <div class="overflow-hidden rounded-2xl border border-border bg-surface shadow-soft-sm">
                            <div class="h-20 border-b border-border {{ $token['class'] }}"></div>
                            <div class="p-3">
                                <p class="text-sm font-semibold text-text">{{ $token['name'] }}</p>
                                <p class="mt-0.5 font-mono text-xs text-text/60">{{ $token['hex'] }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-card>
        </section>

        <section id="botones" aria-labelledby="buttons-title">
            <x-card title="Botones" subtitle="Variantes, tamaños y estados tipo píldora">
                <div class="space-y-6">
                    <div class="flex flex-wrap items-center gap-3">
                        <x-button>Primario</x-button>
                        <x-button variant="secondary">Secundario</x-button>
                        <x-button variant="accent">Acento</x-button>
                        <x-button variant="warning">Advertencia</x-button>
                        <x-button variant="danger">Peligro</x-button>
                        <x-button variant="ghost">Fantasma</x-button>
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <x-button size="sm">Pequeño</x-button>
                        <x-button size="md">Mediano</x-button>
                        <x-button size="lg">Grande</x-button>
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <x-button disabled>Deshabilitado</x-button>
                        <x-button variant="secondary" href="#botones">Como enlace</x-button>
                        <x-button type="submit">Tipo submit</x-button>
                    </div>
                </div>
            </x-card>
        </section>

        <section aria-labelledby="form-title">
            <x-card title="Campos de formulario" subtitle="Etiquetas, ayudas, estados de error y deshabilitado">
                <div class="grid gap-6 md:grid-cols-2">
                    <x-input
                        name="full_name"
                        label="Nombre completo"
                        placeholder="Ej. Ana Pérez"
                        hint="Tal como aparece en tu documento de identidad."
                        required
                    />

                    <x-input
                        name="email"
                        type="email"
                        label="Correo electrónico"
                        value="ana@ejemplo"
                        error="El campo correo electrónico debe ser una dirección de correo electrónico válida."
                        required
                    />

                    <x-select
                        name="role"
                        label="Rol"
                        placeholder="Selecciona un rol"
                        :options="[
                            'admin' => 'Administrador',
                            'collector' => 'Recolector de campo',
                            'viewer' => 'Solo lectura',
                        ]"
                        hint="Define los permisos del usuario dentro del panel."
                        required
                    />

                    <x-select
                        name="status"
                        label="Estado"
                        :options="[
                            'active' => 'Activo',
                            'inactive' => 'Inactivo',
                        ]"
                        selected="active"
                        error="El valor seleccionado en estado no es válido."
                    />

                    <x-input
                        name="disabled_field"
                        label="Campo deshabilitado"
                        value="No editable"
                        hint="Ejemplo de campo bloqueado."
                        disabled
                    />
                </div>
            </x-card>
        </section>

        <section aria-labelledby="badges-title">
            <x-card title="Insignias" subtitle="Etiquetas compactas para estados y categorías">
                <div class="flex flex-wrap items-center gap-3">
                    <x-badge>Primaria</x-badge>
                    <x-badge variant="accent">Acento</x-badge>
                    <x-badge variant="neutral">Neutral</x-badge>
                    <x-badge variant="warning">Advertencia</x-badge>
                    <x-badge variant="danger">Peligro</x-badge>
                </div>
            </x-card>
        </section>

        <section aria-labelledby="alerts-title">
            <x-card title="Alertas" subtitle="Mensajes de retroalimentación con cierre opcional">
                <div class="space-y-4">
                    <x-alert variant="success" title="Guardado correctamente">
                        El registro de campo se sincronizó sin problemas.
                    </x-alert>

                    <x-alert variant="info" title="Información">
                        Recuerda validar los datos antes de enviar el formulario.
                    </x-alert>

                    <x-alert variant="warning" title="Atención" dismissible>
                        Hay datos pendientes por completar antes de continuar.
                    </x-alert>

                    <x-alert variant="danger" title="Error" dismissible>
                        No fue posible guardar el registro. Intenta nuevamente.
                    </x-alert>
                </div>
            </x-card>
        </section>

        <section aria-labelledby="cards-title">
            <h2 id="cards-title" class="sr-only">Tarjetas</h2>
            <div class="grid gap-6 lg:grid-cols-2">
                <x-card title="Tarjeta estándar" subtitle="Encabezado con borde y fondo claro">
                    <p class="text-sm text-text/70">
                        Contenedor base con bordes muy redondeados y sombra suave para agrupar contenido.
                    </p>

                    <x-slot:footer>
                        <p class="text-xs text-text/60">Pie de tarjeta reutilizable.</p>
                    </x-slot:footer>
                </x-card>

                <x-card title="Encabezado destacado" subtitle="Degradado verde de marca" highlight>
                    <p class="text-sm text-text/70">
                        Usa la variante <code class="rounded bg-background px-1.5 py-0.5 font-mono text-xs text-text">highlight</code>
                        para encabezados principales con el degradado verde del proyecto.
                    </p>
                </x-card>
            </div>
        </section>

        <section aria-labelledby="modal-title">
            <x-card title="Modal" subtitle="Controlado con eventos de Alpine incluido en Livewire" highlight>
                <div class="flex flex-wrap items-center gap-4">
                    <x-button
                        x-data="{}"
                        x-on:click="$dispatch('open-modal', 'demo-modal')"
                    >
                        Abrir modal de ejemplo
                    </x-button>
                    <p class="text-sm text-text/70">
                        El botón despacha el evento <code class="rounded bg-background px-1.5 py-0.5 font-mono text-xs text-text">open-modal</code>.
                    </p>
                </div>
            </x-card>
        </section>

        <footer class="pb-4 text-center text-xs text-text/50">
            Esta vista solo está disponible cuando <code class="font-mono">APP_ENV=local</code>.
        </footer>
    </main>

    <x-modal name="demo-modal" title="Nuevo registro de campo" max-width="xl">
        <div class="space-y-5">
            <x-alert variant="info" title="Demostración">
                Este modal se controla con eventos de Alpine, incluido con Livewire.
            </x-alert>

            <x-input
                name="modal_species"
                label="Especie observada"
                placeholder="Ej. Caimán llanero"
                required
            />

            <x-select
                name="modal_habitat"
                label="Hábitat"
                placeholder="Selecciona un hábitat"
                :options="[
                    'wetland' => 'Humedal',
                    'forest' => 'Bosque',
                    'savanna' => 'Sabana',
                ]"
                required
            />
        </div>

        <x-slot:footer>
            <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'demo-modal')">
                Cancelar
            </x-button>
            <x-button x-on:click="$dispatch('close-modal', 'demo-modal')">
                Aceptar
            </x-button>
        </x-slot:footer>
    </x-modal>

    @livewireScripts
</body>
</html>
