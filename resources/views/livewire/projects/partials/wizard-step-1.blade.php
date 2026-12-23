<div>
    <h2 class="text-2xl font-bold tracking-tight text-text sm:text-3xl">¿Cómo quieres empezar?</h2>
    <p class="mt-2 text-sm leading-relaxed text-text/65 sm:text-base">
        Elige una opción. Si usas una plantilla, completaremos algunos datos por ti y podrás cambiarlos.
    </p>

    @error('templateKey')
        <p class="mt-3 text-sm text-danger" role="alert">{{ $message }}</p>
    @enderror

    <div class="mt-6 grid gap-4 sm:grid-cols-2">
        <button
            type="button"
            wire:click="selectTemplate('blank')"
            aria-pressed="{{ $templateKey === 'blank' ? 'true' : 'false' }}"
            class="flex h-full w-full items-start gap-4 rounded-3xl border-2 p-4 text-left transition focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/40 sm:p-5 {{ $templateKey === 'blank' ? 'border-primary bg-primary/5 shadow-soft-sm' : 'border-border bg-surface hover:border-primary/40 hover:bg-background/50' }}"
        >
            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-background text-primary" aria-hidden="true">
                <x-project-icon name="folder" class="h-6 w-6" />
            </span>

            <span class="min-w-0 flex-1">
                <span class="flex items-start justify-between gap-2">
                    <span class="text-base font-semibold text-text">Desde cero</span>
                    @if ($templateKey === 'blank')
                        <span class="shrink-0 rounded-full bg-primary px-2.5 py-1 text-[11px] font-semibold text-white">Elegida</span>
                    @endif
                </span>
                <span class="mt-1 block text-sm leading-relaxed text-text/60">
                    Empieza con un proyecto nuevo y escribe tú mismo los datos.
                </span>
            </span>
        </button>

        @foreach ($templates as $key => $template)
            @php
                $tplIcon = (string) ($template['icon'] ?? 'folder');
                $tplColor = strtoupper((string) ($template['color'] ?? '#1F5C33'));

                if (! array_key_exists($tplIcon, $iconOptions)) {
                    $tplIcon = 'folder';
                }

                if (! array_key_exists($tplColor, $colorOptions)) {
                    $tplColor = '#1F5C33';
                }
            @endphp

            <button
                type="button"
                wire:key="template-option-{{ $key }}"
                wire:click="selectTemplate('{{ $key }}')"
                aria-pressed="{{ $templateKey === $key ? 'true' : 'false' }}"
                class="flex h-full w-full items-start gap-4 rounded-3xl border-2 p-4 text-left transition focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/40 sm:p-5 {{ $templateKey === $key ? 'border-primary bg-primary/5 shadow-soft-sm' : 'border-border bg-surface hover:border-primary/40 hover:bg-background/50' }}"
            >
                <span
                    class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl text-white shadow-soft-sm"
                    style="background-color: {{ $tplColor }}"
                    aria-hidden="true"
                >
                    <x-project-icon :name="$tplIcon" class="h-6 w-6" />
                </span>

                <span class="min-w-0 flex-1">
                    <span class="flex items-start justify-between gap-2">
                        <span class="text-base font-semibold text-text">{{ $template['title'] ?? $key }}</span>
                        @if ($templateKey === $key)
                            <span class="shrink-0 rounded-full bg-primary px-2.5 py-1 text-[11px] font-semibold text-white">Elegida</span>
                        @endif
                    </span>
                    <span class="mt-1 block text-sm leading-relaxed text-text/60">
                        {{ $template['hint'] ?? '' }}
                    </span>
                </span>
            </button>
        @endforeach
    </div>

    <p class="mt-5 text-xs leading-relaxed text-text/50">
        Las plantillas solo completan los datos iniciales del proyecto. Todavía no crean formularios.
    </p>
</div>
