@php
    $previewColor = preg_match('/^#[0-9A-Fa-f]{6}$/', $color) === 1 ? $color : '#1F5C33';
@endphp

<div class="mx-auto max-w-4xl space-y-6">
    <div>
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

        <p class="mt-5 text-sm font-semibold uppercase tracking-[0.18em] text-primary">
            Proyecto
        </p>
        <h2 class="mt-1 text-2xl font-bold tracking-tight text-text sm:text-3xl">
            Editar proyecto
        </h2>
        <p class="mt-2 text-sm leading-relaxed text-text/65">
            Actualiza la información básica del proyecto. Los formularios, celulares, trabajadores y registros se gestionan desde el detalle.
        </p>
    </div>

    <form wire:submit="save" class="space-y-6" novalidate>
        <x-card padding="p-6 sm:p-8">
            <div class="space-y-6">
                <div>
                    <h3 class="text-base font-semibold text-text">Información general</h3>
                    <p class="mt-1 text-sm text-text/60">Define cómo se identificará el proyecto dentro del panel.</p>
                </div>

                <x-input
                    name="name"
                    label="Nombre del proyecto"
                    placeholder="Ej. Vigilancia sanitaria en comunidades rurales"
                    wire:model="name"
                    autocomplete="off"
                    required
                />

                <x-textarea
                    name="description"
                    label="Descripción"
                    placeholder="Describe el objetivo, el alcance o el contexto del proyecto."
                    hint="Opcional. Máximo 2000 caracteres."
                    wire:model="description"
                    rows="4"
                />

                <div class="grid gap-5 sm:grid-cols-2">
                    <x-select
                        name="icon"
                        label="Icono"
                        :options="$iconOptions"
                        :selected="$icon"
                        wire:model.live="icon"
                        required
                    />

                    <div>
                        <label for="color" class="mb-1.5 block text-sm font-medium text-text">
                            Color
                            <span class="text-danger" aria-hidden="true">*</span>
                        </label>

                        <div class="flex items-center gap-3">
                            <input
                                id="color"
                                type="color"
                                wire:model.live="color"
                                class="h-12 w-16 shrink-0 cursor-pointer rounded-2xl border border-border bg-surface p-1 shadow-soft-sm transition focus:outline-none focus:ring-2 focus:ring-primary/20"
                            >
                            <div class="min-w-0">
                                <p class="text-sm font-semibold uppercase tracking-wide text-text">{{ $color ?: '#1F5C33' }}</p>
                                <p class="mt-0.5 text-xs leading-relaxed text-text/55">Elige un color oscuro para un buen contraste.</p>
                            </div>
                        </div>

                        @error('color')
                            <p class="mt-1.5 text-sm text-danger">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="flex items-center gap-3 rounded-2xl border border-border bg-background/60 p-3">
                    <span
                        class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl text-white shadow-soft-sm"
                        style="background-color: {{ $previewColor }}"
                        aria-hidden="true"
                    >
                        <x-project-icon :name="$icon" class="h-5 w-5" />
                    </span>
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-text">{{ $name !== '' ? $name : 'Vista previa del proyecto' }}</p>
                        <p class="mt-0.5 text-xs text-text/55">{{ $iconOptions[$icon] ?? 'Icono del proyecto' }}</p>
                    </div>
                </div>

                <div class="grid gap-5 sm:grid-cols-2">
                    <x-select
                        name="status"
                        label="Estado"
                        :options="$statusOptions"
                        :selected="$status"
                        wire:model="status"
                        required
                    />

                    <div class="hidden sm:block" aria-hidden="true"></div>

                    <x-input
                        name="start_date"
                        type="date"
                        label="Fecha de inicio"
                        hint="Opcional."
                        wire:model="start_date"
                    />

                    <x-input
                        name="end_date"
                        type="date"
                        label="Fecha de fin"
                        hint="Opcional. Debe ser igual o posterior a la fecha de inicio."
                        wire:model="end_date"
                    />
                </div>
            </div>
        </x-card>

        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
            <x-button
                variant="secondary"
                wire:click="cancel"
                wire:loading.attr="disabled"
                wire:target="cancel"
            >
                Cancelar
            </x-button>
            <x-button type="submit" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">Guardar cambios</span>
                <span wire:loading wire:target="save">Guardando...</span>
            </x-button>
        </div>
    </form>
</div>
