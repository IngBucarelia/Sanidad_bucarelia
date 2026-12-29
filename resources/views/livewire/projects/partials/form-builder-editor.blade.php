@php
    $usingCatalog = trim($catalogId) !== '';
    $selectedPosition = (int) ($selectedIndex ?? 0) + 1;
@endphp

<div class="min-w-0">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-primary">Editor</p>
            <div class="mt-1 flex items-center gap-2">
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-background text-primary" aria-hidden="true">
                    <x-form-icon :name="$preview['type']" class="h-4 w-4" />
                </span>
                <h3 class="min-w-0 break-words text-lg font-semibold text-text">
                    {{ $selectedScreen?->isFixed() ? $selectedScreen->typeLabel() : ($selectedScreen?->typeLabel() ?? 'Pantalla') }}
                </h3>
            </div>
        </div>
        <x-badge variant="neutral">{{ $selectedPosition }} de {{ $totalScreens }}</x-badge>
    </div>

    @if ($isFixed)
        <div class="mt-4 rounded-2xl border border-primary/20 bg-primary/5 p-3.5 text-xs leading-relaxed text-text/70">
            Esta pantalla es fija: conserva su posición, no se puede duplicar ni eliminar. Puedes ajustar su texto y ayuda.
        </div>
    @endif

    @if ($selectedScreen?->isInBranch())
        <div class="mt-4 rounded-2xl border border-accent bg-accent/20 p-3.5 text-xs leading-relaxed text-text/75">
            Esta pantalla está dentro de una rama. Al terminar la rama, la persona vuelve automáticamente al flujo donde se eligió la opción.
        </div>
    @endif

    <div class="mt-5 space-y-5">
        <x-input
            id="screen-title"
            name="title"
            label="Título"
            placeholder="Escribe la pregunta o el mensaje principal"
            hint="Es lo primero que verá la persona en esta pantalla."
            wire:model.live.debounce.400ms="title"
            required
            maxlength="255"
            autocomplete="off"
        />

        <x-textarea
            id="screen-help"
            name="helpText"
            label="Ayuda"
            rows="3"
            placeholder="Ej. Elige la opción que mejor describa lo que observaste."
            hint="Explica brevemente qué debe hacer la persona. Puedes dejarlo vacío."
            wire:model.live.debounce.400ms="helpText"
            maxlength="5000"
        />

        <div class="rounded-2xl border border-primary/20 bg-primary/5 p-4">
            <label for="screen-next-target" class="block text-sm font-semibold text-text">Siguiente pantalla</label>
            <p class="mt-1 text-xs leading-relaxed text-text/55">
                Este enlace reemplaza el orden visual. Déjalo vacío para terminar cuando no exista un destino explícito.
            </p>
            <select
                id="screen-next-target"
                wire:model.live="nextScreenId"
                @disabled($selectedScreen?->isStart())
                class="mt-3 block w-full rounded-2xl border border-border bg-surface px-3.5 py-2.5 text-sm text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20 disabled:bg-background disabled:text-text/55"
            >
                <option value="">Sin destino</option>
                @foreach ($targetScreenOptions as $targetId => $targetTitle)
                    <option value="{{ $targetId }}">{{ $targetTitle }}</option>
                @endforeach
            </select>
            @error('nextScreenId')
                <p class="mt-1.5 text-sm text-danger">{{ $message }}</p>
            @enderror
        </div>

        @if ($selectedScreen?->type === \App\Models\FormScreen::TYPE_UNKNOWN)
            <div class="rounded-2xl border border-warning/50 bg-warning/10 p-4">
                <p class="text-sm font-semibold text-text">Control no reconocido</p>
                <p class="mt-1 break-all font-mono text-xs text-text/70">{{ $selectedScreen->source_type ?? 'Type no disponible' }}</p>
                <p class="mt-1 text-xs text-text/65">{{ $selectedScreen->source_metadata['source_name'] ?? $selectedScreen->title }}</p>
            </div>
        @endif

        <label for="screen-required" class="flex items-start gap-3 rounded-2xl border border-border bg-background/40 p-4 {{ $isFixed ? 'cursor-default' : 'cursor-pointer' }}">
            <input
                id="screen-required"
                type="checkbox"
                wire:model.live="isRequired"
                @disabled($isFixed)
                class="mt-0.5 h-4 w-4 rounded border-border accent-primary focus:ring-2 focus:ring-primary/30 disabled:cursor-not-allowed disabled:opacity-60"
            >
            <span>
                <span class="block text-sm font-medium text-text">Obligatorio</span>
                <span class="mt-0.5 block text-xs leading-relaxed text-text/60">
                    {{ $isFixed ? 'Las pantallas fijas tienen una regla de obligatoriedad propia.' : 'La persona deberá responder esta pantalla para continuar.' }}
                </span>
            </span>
        </label>
        @error('isRequired')
            <p class="-mt-3 text-sm text-danger" role="alert">{{ $message }}</p>
        @enderror

        <label for="screen-return-point" class="flex items-start gap-3 rounded-2xl border border-border bg-background/40 p-4 {{ $isFixed ? 'cursor-default' : 'cursor-pointer' }}">
            <input
                id="screen-return-point"
                type="checkbox"
                wire:model.live="isReturnPoint"
                @disabled($isFixed)
                class="mt-0.5 h-4 w-4 rounded border-border accent-primary focus:ring-2 focus:ring-primary/30 disabled:cursor-not-allowed disabled:opacity-60"
            >
            <span>
                <span class="block text-sm font-medium text-text">Punto de retorno</span>
                <span class="mt-0.5 block text-xs leading-relaxed text-text/60">
                    {{ $isFixed ? 'Las pantallas fijas no se pueden usar como punto de retorno.' : 'Después de guardar, la persona puede volver a esta pantalla sin perder las respuestas anteriores (por ejemplo, observador o lote).' }}
                </span>
            </span>
        </label>
        @error('isReturnPoint')
            <p class="-mt-3 text-sm text-danger" role="alert">{{ $message }}</p>
        @enderror

        @if ($isNumber)
            <div class="space-y-3">
                <div>
                    <h4 class="text-sm font-semibold text-text">Límites del número</h4>
                    <p class="mt-1 text-xs leading-relaxed text-text/55">Ambos son opcionales. Si defines los dos, el máximo debe ser mayor o igual al mínimo.</p>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input
                        id="screen-min-value"
                        name="minValue"
                        type="number"
                        step="any"
                        label="Valor mínimo"
                        placeholder="Sin mínimo"
                        hint="Ej. 0"
                        wire:model.live.debounce.400ms="minValue"
                    />
                    <x-input
                        id="screen-max-value"
                        name="maxValue"
                        type="number"
                        step="any"
                        label="Valor máximo"
                        placeholder="Sin máximo"
                        hint="Ej. 100"
                        wire:model.live.debounce.400ms="maxValue"
                    />
                </div>
            </div>
        @endif

        @if ($isPhoto)
            <div class="space-y-3">
                <x-input
                    id="screen-max-photos"
                    name="maxPhotos"
                    type="number"
                    min="1"
                    max="50"
                    step="1"
                    label="Cantidad máxima de fotos"
                    hint="Elige un número entre 1 y 50."
                    wire:model.live.debounce.400ms="maxPhotos"
                    required
                />
            </div>
        @endif

        @if ($isChoice)
            @php
                $catalogSelectOptions = ['' => 'Crear opciones propias'] + $catalogs->pluck('name', 'id')->all();
            @endphp

            <div class="space-y-4 rounded-2xl border border-border bg-background/30 p-4">
                @if ($preview['type'] === \App\Models\FormScreen::TYPE_LIST_WITH_QUANTITIES)
                    <div class="rounded-2xl border border-primary/20 bg-primary/5 p-3 text-xs leading-relaxed text-text/70">
                        En esta pantalla la persona verá todas las opciones con un campo numérico entero (mínimo 0).
                    </div>
                @elseif ($preview['type'] === \App\Models\FormScreen::TYPE_SINGLE_CHOICE_WITH_NUMBER)
                    <div class="rounded-2xl border border-primary/20 bg-primary/5 p-3 text-xs leading-relaxed text-text/70">
                        La persona elegirá una sola opción y después escribirá el valor numérico correspondiente. Puedes usar límites mínimos y máximos.
                    </div>
                @endif

                <x-select
                    id="screen-catalog"
                    name="catalogId"
                    label="¿De dónde salen las opciones?"
                    :options="$catalogSelectOptions"
                    :selected="$catalogId"
                    hint="Puedes escribir las opciones aquí o usar una lista reutilizable de la empresa."
                    wire:model.live="catalogId"
                />

                @if ($usingCatalog)
                    <div class="rounded-2xl border border-primary/20 bg-surface p-4">
                        @if ($selectedCatalog)
                            <p class="text-sm font-semibold text-text">{{ $selectedCatalog->name }}</p>
                            <p class="mt-1 text-xs leading-relaxed text-text/60">
                                Esta pantalla usará los elementos de la lista. Se mostrarán como opciones de solo texto.
                            </p>

                            @if ($selectedCatalog->items->isEmpty())
                                <p class="mt-3 rounded-xl bg-warning/10 p-3 text-xs text-text/70">
                                    Esta lista aún no tiene elementos. Agrega algunos para que aparezcan aquí.
                                </p>
                            @else
                                <ul class="mt-3 flex flex-wrap gap-2">
                                    @foreach ($selectedCatalog->items->take(8) as $catalogItem)
                                        <li class="rounded-full border border-border bg-background px-2.5 py-1 text-xs font-medium text-text/70">
                                            {{ $catalogItem->label }}
                                        </li>
                                    @endforeach
                                    @if ($selectedCatalog->items->count() > 8)
                                        <li class="rounded-full px-2.5 py-1 text-xs font-medium text-text/55">
                                            +{{ $selectedCatalog->items->count() - 8 }} más
                                        </li>
                                    @endif
                                </ul>
                            @endif

                            @if ($canViewCatalogs)
                                <x-button
                                    href="{{ route('catalogs.show', $selectedCatalog) }}"
                                    wire:navigate
                                    variant="secondary"
                                    size="sm"
                                    class="mt-4"
                                >
                                    Administrar lista
                                </x-button>
                            @endif
                        @else
                            <p class="text-sm leading-relaxed text-danger">
                                La lista seleccionada ya no está disponible. Elige otra o vuelve a «Crear opciones propias».
                            </p>
                        @endif
                    </div>
                @else
                    @if ($preview['type'] !== \App\Models\FormScreen::TYPE_LIST_WITH_QUANTITIES)
                    <div>
                        <p class="text-sm font-medium text-text">Vista de las opciones</p>
                        <p class="mt-1 text-xs leading-relaxed text-text/55">Así se verán las opciones en el celular.</p>

                        <div class="mt-2.5 grid gap-2 sm:grid-cols-3" role="group" aria-label="Vista de las opciones">
                            @foreach (\App\Models\FormScreen::DISPLAY_OPTIONS as $displayKey => $displayLabel)
                                @php
                                    $displayHint = match ($displayKey) {
                                        \App\Models\FormScreen::DISPLAY_TEXT_ONLY => 'Solo el texto',
                                        \App\Models\FormScreen::DISPLAY_TEXT_WITH_ICON => 'Texto e icono o imagen',
                                        default => 'Solo icono o imagen',
                                    };
                                @endphp
                                <button
                                    type="button"
                                    wire:click="setOptionsDisplay('{{ $displayKey }}')"
                                    aria-pressed="{{ $optionsDisplay === $displayKey ? 'true' : 'false' }}"
                                    class="rounded-2xl border-2 px-3 py-2.5 text-left transition focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 {{ $optionsDisplay === $displayKey ? 'border-primary bg-primary/5 text-primary' : 'border-border bg-surface text-text/70 hover:border-primary/40 hover:bg-background/50' }}"
                                >
                                    <span class="block text-xs font-semibold">{{ $displayLabel }}</span>
                                    <span class="mt-0.5 block text-[11px] font-normal text-text/50">{{ $displayHint }}</span>
                                </button>
                            @endforeach
                        </div>
                        @error('optionsDisplay')
                            <p class="mt-2 text-sm text-danger" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                    @endif

                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p class="text-sm font-medium text-text">Opciones</p>
                                <p class="mt-0.5 text-xs leading-relaxed text-text/55">Agrega las respuestas posibles. Cada opción necesita texto; si usas iconos, elige un icono o sube una imagen.</p>
                            </div>
                            <button
                                type="button"
                                wire:click="addOption"
                                wire:loading.attr="disabled"
                                wire:target="addOption"
                                class="inline-flex items-center gap-1.5 rounded-full border border-border bg-surface px-3 py-1.5 text-xs font-semibold text-primary shadow-soft-sm transition hover:bg-background focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 disabled:cursor-wait disabled:opacity-60"
                            >
                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                                </svg>
                                Agregar opción
                            </button>
                        </div>

                        @error('options')
                            <p class="mt-2 text-sm text-danger" role="alert">{{ $message }}</p>
                        @enderror

                        @if ($options === [])
                            <div class="mt-3 rounded-2xl border border-dashed border-border bg-surface px-4 py-6 text-center text-sm text-text/60">
                                Aún no hay opciones. Usa «Agregar opción» para crear la primera.
                            </div>
                        @else
                            <div class="mt-3 space-y-3">
                                @foreach ($options as $index => $option)
                                    @php
                                        $optionId = isset($option['id']) && $option['id'] !== null ? $option['id'] : null;
                                        $optionImagePath = $option['image_path'] ?? null;
                                        $optionImageUrl = filled($optionImagePath) ? \Illuminate\Support\Facades\Storage::disk('public')->url($optionImagePath) : null;
                                        $optionUpload = $optionImageUploads[$index] ?? null;
                                        $optionLabelError = $errors->first('options.'.$index.'.label');
                                    @endphp

                                    <div
                                        wire:key="builder-option-{{ $optionId ?? 'new-'.$index }}"
                                        class="rounded-2xl border border-border bg-surface p-3"
                                    >
                                        <div class="flex items-start gap-2">
                                            <div class="min-w-0 flex-1">
                                                <label for="option-label-{{ $index }}" class="mb-1.5 block text-xs font-medium text-text">
                                                    Texto de la opción {{ $index + 1 }}
                                                </label>
                                                <input
                                                    id="option-label-{{ $index }}"
                                                    type="text"
                                                    value="{{ $option['label'] ?? '' }}"
                                                    placeholder="Ej. Plaga detectada"
                                                    maxlength="255"
                                                    autocomplete="off"
                                                    wire:model.live.debounce.400ms="options.{{ $index }}.label"
                                                    @if ($optionLabelError) aria-invalid="true" aria-describedby="option-label-error-{{ $index }}" @endif
                                                    class="block w-full rounded-2xl border bg-surface px-3.5 py-2 text-sm text-text placeholder:text-text/40 shadow-soft-sm transition focus:outline-none focus:ring-2 {{ $optionLabelError ? 'border-danger focus:border-danger focus:ring-danger/20' : 'border-border focus:border-primary focus:ring-primary/20' }}"
                                                >
                                                @if ($optionLabelError)
                                                    <p id="option-label-error-{{ $index }}" class="mt-1.5 text-sm text-danger">{{ $optionLabelError }}</p>
                                                @endif

                                                <label for="option-target-{{ $index }}" class="mb-1 mt-3 block text-xs font-medium text-text">
                                                    Destino de esta opción
                                                </label>
                                                <select
                                                    id="option-target-{{ $index }}"
                                                    wire:model.live="options.{{ $index }}.target_screen_id"
                                                    class="block w-full rounded-2xl border border-border bg-surface px-3.5 py-2 text-xs text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                                                >
                                                    <option value="">Destino por defecto</option>
                                                    @foreach ($targetScreenOptions as $targetId => $targetTitle)
                                                        <option value="{{ $targetId }}">{{ $targetTitle }}</option>
                                                    @endforeach
                                                </select>
                                            </div>

                                            <div class="flex shrink-0 items-center gap-1 pt-6">
                                                <button
                                                    type="button"
                                                    wire:click="moveOption({{ $index }}, -1)"
                                                    @disabled($loop->first)
                                                    class="flex h-8 w-8 items-center justify-center rounded-full text-text/60 transition hover:bg-background hover:text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 disabled:cursor-not-allowed disabled:opacity-30"
                                                    aria-label="Subir opción {{ $index + 1 }}"
                                                    title="Subir opción"
                                                >
                                                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                        <path fill-rule="evenodd" d="M14.77 12.79a.75.75 0 0 1-1.06-.02L10 8.832l-3.71 3.938a.75.75 0 1 1-1.08-1.04l4.25-4.5a.75.75 0 0 1 1.08 0l4.25 4.5a.75.75 0 0 1-.02 1.06Z" clip-rule="evenodd" />
                                                    </svg>
                                                </button>
                                                <button
                                                    type="button"
                                                    wire:click="moveOption({{ $index }}, 1)"
                                                    @disabled($loop->last)
                                                    class="flex h-8 w-8 items-center justify-center rounded-full text-text/60 transition hover:bg-background hover:text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 disabled:cursor-not-allowed disabled:opacity-30"
                                                    aria-label="Bajar opción {{ $index + 1 }}"
                                                    title="Bajar opción"
                                                >
                                                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                        <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.168l3.71-3.938a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd" />
                                                    </svg>
                                                </button>
                                                <button
                                                    type="button"
                                                    wire:click="removeOption({{ $index }})"
                                                    wire:confirm="¿Eliminar esta opción de la pantalla?"
                                                    class="flex h-8 w-8 items-center justify-center rounded-full text-danger transition hover:bg-danger/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-danger/30"
                                                    aria-label="Eliminar opción {{ $index + 1 }}"
                                                    title="Eliminar opción"
                                                >
                                                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                        <path fill-rule="evenodd" d="M8.75 1A2.75 2.75 0 0 0 6 3.75v.443c-.795.077-1.584.176-2.365.298a.75.75 0 1 0 .23 1.482l.149-.022.841 10.518A2.75 2.75 0 0 0 7.596 19h4.807a2.75 2.75 0 0 0 2.742-2.53l.841-10.52.149.023a.75.75 0 0 0 .23-1.482A41.03 41.03 0 0 0 14 4.193V3.75A2.75 2.75 0 0 0 11.25 1h-2.5ZM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4ZM8.58 7.72a.75.75 0 0 0-1.5.06l.3 7.5a.75.75 0 1 0 1.5-.06l-.3-7.5Zm4.34.06a.75.75 0 1 0-1.5-.06l-.3 7.5a.75.75 0 1 0 1.5.06l.3-7.5Z" clip-rule="evenodd" />
                                                    </svg>
                                                </button>
                                            </div>
                                        </div>

                                        <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                            <div>
                                                <label for="option-icon-{{ $index }}" class="mb-1.5 block text-xs font-medium text-text">Icono</label>
                                                <select
                                                    id="option-icon-{{ $index }}"
                                                    wire:model.live="options.{{ $index }}.icon"
                                                    class="block w-full appearance-none rounded-2xl border border-border bg-surface px-3.5 py-2 text-sm text-text shadow-soft-sm transition focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                                                >
                                                    <option value="">Sin icono</option>
                                                    @foreach (\App\Models\FormScreen::OPTION_ICON_OPTIONS as $iconKey => $iconLabel)
                                                        <option value="{{ $iconKey }}" @selected(($option['icon'] ?? '') === $iconKey)>{{ $iconLabel }}</option>
                                                    @endforeach
                                                </select>
                                                @error('options.'.$index.'.icon')
                                                    <p class="mt-1.5 text-sm text-danger" role="alert">{{ $message }}</p>
                                                @enderror
                                            </div>

                                            <div>
                                                <label for="option-image-{{ $index }}" class="mb-1.5 block text-xs font-medium text-text">O imagen</label>
                                                <input
                                                    id="option-image-{{ $index }}"
                                                    type="file"
                                                    accept="image/jpeg,image/png,image/webp"
                                                    wire:model="optionImageUploads.{{ $index }}"
                                                    class="block w-full cursor-pointer rounded-2xl border border-border bg-surface text-xs text-text file:mr-3 file:border-0 file:bg-background file:px-3 file:py-2 file:text-xs file:font-semibold file:text-primary hover:file:bg-accent/50 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
                                                >
                                                <p class="mt-1 text-[11px] leading-relaxed text-text/50">JPG, PNG o WEBP. Máximo 2 MB.</p>
                                                @error('optionImageUploads.'.$index)
                                                    <p class="mt-1.5 text-sm text-danger" role="alert">{{ $message }}</p>
                                                @enderror
                                            </div>
                                        </div>

                                        @if ($optionUpload || $optionImageUrl)
                                            <div class="mt-3 flex items-center gap-3 rounded-2xl border border-border bg-background/40 p-2">
                                                @if ($optionUpload)
                                                    <img src="{{ $optionUpload->temporaryUrl() }}" alt="Vista previa de la imagen de la opción" class="h-14 w-14 rounded-xl object-cover">
                                                @elseif ($optionImageUrl)
                                                    <img src="{{ $optionImageUrl }}" alt="Imagen de la opción {{ $index + 1 }}" class="h-14 w-14 rounded-xl object-cover">
                                                @endif
                                                <div class="min-w-0 flex-1">
                                                    <p class="text-xs font-medium text-text">Imagen de la opción</p>
                                                    <p class="mt-0.5 text-[11px] leading-relaxed text-text/55">Se mostrará en lugar del icono.</p>
                                                </div>
                                                @if (! $optionUpload)
                                                    <button
                                                        type="button"
                                                        wire:click="removeOptionImage({{ $index }})"
                                                        wire:confirm="¿Quitar la imagen de esta opción?"
                                                        class="rounded-full px-2.5 py-1 text-xs font-semibold text-danger transition hover:bg-danger/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-danger/30"
                                                        aria-label="Quitar imagen de la opción {{ $index + 1 }}"
                                                    >
                                                        Quitar
                                                    </button>
                                                @endif
                                            </div>
                                        @endif

                                        @error('options.'.$index.'.media')
                                            <p class="mt-2 text-sm text-danger" role="alert">{{ $message }}</p>
                                        @enderror
                                        @error('options.'.$index.'.image_path')
                                            <p class="mt-2 text-sm text-danger" role="alert">{{ $message }}</p>
                                        @enderror
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif
            </div>

            @if ($isSingleChoice)
                @php
                    $branchEntries = [];

                    if ($usingCatalog) {
                        if ($selectedCatalog) {
                            foreach ($selectedCatalog->items as $catalogItem) {
                                $branchEntries[] = [
                                    'type' => 'catalog_item',
                                    'id' => (int) $catalogItem->id,
                                    'label' => (string) $catalogItem->label,
                                    'count' => count($catalogItemBranches[(int) $selectedScreenId][(int) $catalogItem->id] ?? []),
                                ];
                            }
                        }
                    } else {
                        foreach ($preview['options'] as $previewOption) {
                            $branchEntries[] = [
                                'type' => 'option',
                                'id' => $previewOption['id'] !== null ? (int) $previewOption['id'] : null,
                                'label' => (string) $previewOption['label'],
                                'count' => (int) ($previewOption['branch_count'] ?? 0),
                            ];
                        }
                    }
                @endphp

                <div class="rounded-2xl border border-border bg-background/30 p-4">
                    <div>
                        <h4 class="text-sm font-semibold text-text">Ramas por opción</h4>
                        <p class="mt-1 text-xs leading-relaxed text-text/55">
                            En selección única, una opción puede llevar a una rama con sus propias pantallas. Al terminar la rama se vuelve al flujo principal y puedes crear ramas dentro de otras ramas.
                        </p>
                    </div>

                    @if ($branchEntries === [])
                        <p class="mt-3 rounded-xl border border-dashed border-border bg-surface p-3 text-xs leading-relaxed text-text/60">
                            @if ($usingCatalog)
                                La lista seleccionada no tiene elementos disponibles para crear ramas.
                            @else
                                Agrega opciones a la pantalla para poder crear ramas.
                            @endif
                        </p>
                    @else
                        <ul class="mt-3 space-y-2">
                            @foreach ($branchEntries as $branchEntry)
                                <li class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-border bg-surface p-2.5">
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-xs font-semibold text-text" title="{{ $branchEntry['label'] }}">
                                            {{ $branchEntry['label'] }}
                                        </p>
                                        <p class="mt-0.5 text-[11px] text-text/55">
                                            @if ($branchEntry['count'] === 0)
                                                Sin rama: al elegirla sigue el flujo normal.
                                            @elseif ($branchEntry['count'] === 1)
                                                1 pantalla en su rama.
                                            @else
                                                {{ $branchEntry['count'] }} pantallas en su rama.
                                            @endif
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        wire:click="startAddBranchScreen('{{ $branchEntry['type'] }}', {{ (int) ($branchEntry['id'] ?? 0) }})"
                                        wire:loading.attr="disabled"
                                        wire:target="startAddBranchScreen"
                                        @disabled($branchEntry['id'] === null)
                                        title="{{ $branchEntry['id'] === null ? 'Espera a que se guarde la opción para agregar su rama' : 'Agregar una pantalla a la rama de esta opción' }}"
                                        class="inline-flex shrink-0 items-center gap-1 rounded-full border border-border bg-background px-2.5 py-1.5 text-[11px] font-semibold text-primary transition hover:bg-accent/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 disabled:cursor-not-allowed disabled:opacity-40"
                                    >
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                            <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                                        </svg>
                                        Agregar a la rama
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif
        @elseif ($isNumber || $isPhoto)
            {{-- La configuración de número y foto ya se muestra arriba. --}}
        @else
            <div class="rounded-2xl border border-border bg-background/40 p-4 text-xs leading-relaxed text-text/60">
                {{ match ($preview['type']) {
                    \App\Models\FormScreen::TYPE_TEXT => 'La persona verá un cuadro de texto libre para escribir su respuesta o nota.',
                    \App\Models\FormScreen::TYPE_DATE => 'La persona podrá elegir una fecha desde el calendario del celular.',
                    default => 'Esta pantalla no necesita configuración adicional.',
                } }}
            </div>
        @endif

        @if ($isSave || count($saveButtons) > 0)
            <section class="space-y-3 rounded-2xl border border-primary/20 bg-primary/5 p-4">
                <div>
                    <h4 class="text-sm font-semibold text-text">Botones de guardar</h4>
                    <p class="mt-1 text-xs leading-relaxed text-text/55">
                        Cada botón guarda el registro con GPS y continúa a su destino, conservando las respuestas.
                    </p>
                </div>
                @forelse ($saveButtons as $buttonIndex => $button)
                    <div class="rounded-2xl border border-border bg-surface p-3" wire:key="save-button-{{ $button['id'] ?? 'new-'.$buttonIndex }}">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <x-input
                                id="save-button-label-{{ $buttonIndex }}"
                                name="saveButtons.{{ $buttonIndex }}.label"
                                label="Texto del botón"
                                wire:model.live.debounce.400ms="saveButtons.{{ $buttonIndex }}.label"
                            />
                            <x-input
                                id="save-button-color-{{ $buttonIndex }}"
                                name="saveButtons.{{ $buttonIndex }}.color"
                                label="Color original"
                                hint="Se conserva el valor de CyberTracker."
                                wire:model.live.debounce.400ms="saveButtons.{{ $buttonIndex }}.color"
                            />
                        </div>
                        <label for="save-button-target-{{ $buttonIndex }}" class="mt-3 block text-xs font-medium text-text">
                            Destino después de guardar
                        </label>
                        <select
                            id="save-button-target-{{ $buttonIndex }}"
                            wire:model.live="saveButtons.{{ $buttonIndex }}.target_screen_id"
                            class="mt-1 block w-full rounded-2xl border border-border bg-surface px-3.5 py-2 text-sm text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                        >
                            <option value="">Terminar y volver a proyectos</option>
                            @foreach ($targetScreenOptions as $targetId => $targetTitle)
                                <option value="{{ $targetId }}">{{ $targetTitle }}</option>
                            @endforeach
                        </select>
                    </div>
                @empty
                    <p class="text-xs text-text/60">Esta pantalla no contiene botones de guardar.</p>
                @endforelse
            </section>
        @endif
    </div>
</div>
