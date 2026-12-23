<div>
    <h2 class="text-2xl font-bold tracking-tight text-text sm:text-3xl">¿Cómo quieres identificarlo?</h2>
    <p class="mt-2 text-sm leading-relaxed text-text/65 sm:text-base">
        Elige un icono y un color. Así será fácil encontrar tu proyecto en la lista.
    </p>

    <div class="mt-6 grid gap-8 lg:grid-cols-[minmax(0,1fr)_280px]">
        <div class="space-y-7">
            <div>
                <p id="icon-label" class="text-sm font-semibold text-text">Icono</p>
                <p class="mt-1 text-xs leading-relaxed text-text/55">Elige el dibujo que mejor represente tu proyecto.</p>

                <div class="mt-3 grid grid-cols-2 gap-2.5 sm:grid-cols-4" role="group" aria-labelledby="icon-label">
                    @foreach ($iconOptions as $iconKey => $iconLabel)
                        <button
                            type="button"
                            wire:click="selectIcon('{{ $iconKey }}')"
                            aria-pressed="{{ $icon === $iconKey ? 'true' : 'false' }}"
                            class="flex min-h-20 flex-col items-center justify-center gap-2 rounded-2xl border-2 px-2 py-3 text-center text-xs font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/40 {{ $icon === $iconKey ? 'border-primary bg-primary/5 text-primary' : 'border-border bg-surface text-text/70 hover:border-primary/40 hover:bg-background/50' }}"
                        >
                            <x-project-icon :name="$iconKey" class="h-6 w-6" />
                            <span>{{ $iconLabel }}</span>
                        </button>
                    @endforeach
                </div>

                @error('icon')
                    <p class="mt-2 text-sm text-danger" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <p id="color-label" class="text-sm font-semibold text-text">Color</p>
                <p class="mt-1 text-xs leading-relaxed text-text/55">Elige el color que más te guste.</p>

                <div class="mt-3 flex flex-wrap gap-3" role="group" aria-labelledby="color-label">
                    @foreach ($colorOptions as $colorHex => $colorLabel)
                        <button
                            type="button"
                            wire:click="selectColor('{{ $colorHex }}')"
                            aria-label="{{ $colorLabel }}"
                            aria-pressed="{{ $color === $colorHex ? 'true' : 'false' }}"
                            title="{{ $colorLabel }}"
                            class="relative flex h-12 w-12 items-center justify-center rounded-2xl shadow-soft-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/50 focus-visible:ring-offset-2 {{ $color === $colorHex ? 'scale-105 ring-4 ring-primary/30' : 'hover:scale-105' }}"
                            style="background-color: {{ $colorHex }}"
                        >
                            @if ($color === $colorHex)
                                <svg class="h-5 w-5 text-white" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M16.704 5.29a.75.75 0 0 1 .006 1.06l-7.5 7.5a.75.75 0 0 1-1.06 0l-3.5-3.5a.75.75 0 1 1 1.06-1.06l2.97 2.97 6.97-6.97a.75.75 0 0 1 1.054 0Z" clip-rule="evenodd" />
                                </svg>
                            @endif
                        </button>
                    @endforeach
                </div>

                @error('color')
                    <p class="mt-2 text-sm text-danger" role="alert">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div>
            <p class="text-sm font-semibold text-text">Vista previa</p>
            <p class="mt-1 text-xs leading-relaxed text-text/55">Así se verá tu proyecto en la lista.</p>

            <article class="mt-3 overflow-hidden rounded-3xl border border-border bg-surface shadow-soft">
                <div class="h-1.5 w-full" style="background-color: {{ $previewColor }}" aria-hidden="true"></div>

                <div class="p-5">
                    <div class="flex items-start justify-between gap-3">
                        <span
                            class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl text-white shadow-soft-sm"
                            style="background-color: {{ $previewColor }}"
                            aria-hidden="true"
                        >
                            <x-project-icon :name="$previewIcon" class="h-6 w-6" />
                        </span>
                        <x-badge variant="accent">Tu proyecto</x-badge>
                    </div>

                    <h3 class="mt-4 text-lg font-bold tracking-tight text-text">
                        {{ $name !== '' ? $name : 'Nombre de tu proyecto' }}
                    </h3>
                    <p class="mt-1.5 line-clamp-2 text-sm leading-relaxed text-text/65">
                        {{ $description !== '' ? $description : 'Aquí aparecerá la descripción de tu proyecto.' }}
                    </p>

                    <dl class="mt-4 grid grid-cols-2 gap-3 rounded-2xl bg-background/60 p-3 text-xs">
                        <div>
                            <dt class="font-medium uppercase tracking-wide text-text/50">Miembros</dt>
                            <dd class="mt-1 font-semibold text-text">{{ $memberCount }}</dd>
                        </div>
                        <div>
                            <dt class="font-medium uppercase tracking-wide text-text/50">Fechas</dt>
                            <dd class="mt-1 font-medium text-text/75">Sin definir</dd>
                        </div>
                    </dl>
                </div>
            </article>
        </div>
    </div>
</div>
