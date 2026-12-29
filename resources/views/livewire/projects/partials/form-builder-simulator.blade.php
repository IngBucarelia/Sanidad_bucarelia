@php
    $projectName = $projectName ?? config('app.name', 'Sanidad Bucarelia');
@endphp

<div
    x-data="formFlowSimulator(@js($flowDefinition), @js($selectedScreenId ?? null))"
    wire:key="form-flow-simulator-{{ md5((string) json_encode($flowDefinition)) }}-{{ (int) ($selectedScreenId ?? 0) }}"
    class="min-w-0"
>
    <div class="mb-3 flex items-start justify-between gap-2">
        <div class="min-w-0">
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-primary">Simulador interactivo</p>
            <p class="mt-1 text-xs leading-relaxed text-text/55">Recorre el formulario completo sin guardar datos.</p>
        </div>
        <button
            x-show="currentScreen?.type !== 'save' && ! (currentScreen?.buttons || []).length"
            type="button"
            x-on:click="restart()"
            class="shrink-0 rounded-full border border-border bg-surface px-2.5 py-1 text-[10px] font-semibold text-primary shadow-soft-sm transition hover:bg-background focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
            title="Reiniciar simulación"
        >
            Reiniciar
        </button>
    </div>

    <div class="mx-auto w-full max-w-[290px] rounded-[2.25rem] border-[10px] border-text bg-surface shadow-soft">
        <div class="overflow-hidden rounded-[1.55rem] bg-background">
            <div class="flex items-center justify-between px-4 pb-1 pt-3 text-[10px] font-semibold text-text/50">
                <span>9:41</span>
                <span class="h-1.5 w-16 rounded-full bg-text/20" aria-hidden="true"></span>
                <span>100%</span>
            </div>

            <div class="border-b border-border bg-surface px-4 pb-3 pt-1">
                <div class="flex items-center justify-between gap-2 text-[10px] font-semibold text-text/50">
                    <span class="truncate">{{ $projectName }}</span>
                    <span class="shrink-0" x-text="flowLocationLabel()"></span>
                </div>
                <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-background" aria-hidden="true">
                    <div class="h-full rounded-full bg-primary transition-all duration-300" x-bind:style="'width: ' + progressPercent() + '%'"></div>
                </div>
            </div>

            <div class="min-h-[360px] bg-surface px-4 py-5" aria-live="polite">
                <template x-if="completed">
                    <div class="flex min-h-[320px] flex-col items-center justify-center text-center">
                        <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-primary text-white" aria-hidden="true">
                            <x-form-icon name="check" class="h-6 w-6" />
                        </span>
                        <h4 class="mt-3 text-base font-bold text-text">Recorrido completado</h4>
                        <p class="mt-1.5 text-xs leading-relaxed text-text/60">
                            Recorriste el formulario completo sin guardar datos.
                        </p>
                        <button
                            type="button"
                            x-on:click="restart()"
                            class="mt-5 rounded-full bg-primary px-4 py-2.5 text-xs font-semibold text-white transition hover:bg-primary-light focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
                        >
                            Recorrer de nuevo
                        </button>
                    </div>
                </template>

                <template x-if="! completed && currentScreen">
                    <div>
                        <div class="flex items-start justify-between gap-2">
                            <h4 class="break-words text-base font-bold leading-snug text-text" x-text="currentScreen.title || 'Sin título'"></h4>
                            <div class="flex shrink-0 flex-col items-end gap-1">
                                <span
                                    x-show="currentScreen.is_required && currentScreen.type !== 'start'"
                                    class="rounded-full bg-danger/10 px-2 py-0.5 text-[10px] font-semibold text-danger"
                                >Obligatorio</span>
                                <span
                                    x-show="currentScreen.is_return_point"
                                    class="rounded-full bg-accent px-2 py-0.5 text-[10px] font-semibold text-text"
                                >Retorno</span>
                            </div>
                        </div>

                        <p
                            x-show="(currentScreen.help || '') !== ''"
                            x-text="currentScreen.help"
                            class="mt-2 whitespace-pre-line break-words text-xs leading-relaxed text-text/60"
                        ></p>

                        <div class="mt-4">
                            <template x-if="currentScreen.type === 'start'">
                                <div class="rounded-2xl bg-background/70 p-4 text-center">
                                    <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-primary text-white" aria-hidden="true">
                                        <x-form-icon name="start" class="h-6 w-6" />
                                    </span>
                                    <p class="mt-3 text-xs leading-relaxed text-text/55">Pantalla de bienvenida del formulario.</p>
                                </div>
                            </template>

                            <template x-if="currentScreen.type === 'worker_document'">
                                <div class="rounded-2xl border-2 border-primary/20 bg-background/70 p-3 text-center">
                                    <p class="text-xs font-medium text-text/65">En el celular se validará sin conexión.</p>
                                    <div class="mt-3 rounded-xl border border-border bg-surface px-3 py-2.5 text-left text-xs font-semibold text-text/50">
                                        Número de cédula
                                    </div>
                                    <p class="mt-2 text-[11px] leading-relaxed text-text/55">Se mostrará el nombre del trabajador antes de continuar.</p>
                                </div>
                            </template>

                            <template x-if="currentScreen.type === 'save'">
                                <div class="space-y-2">
                                    <template x-for="button in currentScreen.buttons || []" :key="button.id">
                                        <button
                                            type="button"
                                            class="w-full rounded-2xl border-2 border-primary bg-primary px-4 py-3 text-xs font-bold text-white"
                                            x-on:click="saveAndGo(button)"
                                        >
                                            <span x-text="button.label"></span>
                                            <span class="mt-1 block text-[10px] font-medium text-white/75" x-text="'Guarda y va a: ' + destinationTitle(button.target_screen_id)"></span>
                                        </button>
                                    </template>
                                </div>
                            </template>

                            <template x-if="currentScreen.type === 'unknown'">
                                <div class="rounded-2xl border border-warning/50 bg-warning/10 p-3 text-xs">
                                    <p class="font-semibold text-text">Control no reconocido</p>
                                    <p class="mt-1 break-all font-mono text-text/65" x-text="currentScreen.source_type || 'Type no disponible'"></p>
                                    <p class="mt-1 text-text/65" x-text="currentScreen.source_metadata?.source_name || currentScreen.title"></p>
                                </div>
                            </template>

                            <template x-if="currentScreen.type !== 'save' && (currentScreen.buttons || []).length > 0">
                                <div class="mt-3 space-y-2 border-t border-border pt-3">
                                    <template x-for="button in currentScreen.buttons || []" :key="'embedded-' + button.id">
                                        <button
                                            type="button"
                                            class="w-full rounded-2xl border-2 border-primary bg-primary px-4 py-3 text-xs font-bold text-white"
                                            x-on:click="saveAndGo(button)"
                                        >
                                            <span x-text="button.label"></span>
                                            <span class="mt-1 block text-[10px] font-medium text-white/75" x-text="'Guarda y va a: ' + destinationTitle(button.target_screen_id)"></span>
                                        </button>
                                    </template>
                                </div>
                            </template>

                            <template x-if="currentScreen.type === 'single_choice' || currentScreen.type === 'single_choice_with_number' || currentScreen.type === 'multiple_choice'">
                                <div>
                                    <p
                                        x-show="currentScreen.catalog_id !== null && currentScreen.catalog_id !== undefined"
                                        class="mb-2 text-[10px] font-medium text-text/45"
                                        x-text="'Opciones de la lista' + (currentScreen.catalog_name ? ' «' + currentScreen.catalog_name + '»' : '')"
                                    ></p>

                                    <template x-if="currentScreen.options.length === 0">
                                        <div class="rounded-2xl border border-dashed border-border bg-background/40 px-4 py-6 text-center text-xs leading-relaxed text-text/55">
                                            Esta pantalla no tiene opciones para elegir.
                                        </div>
                                    </template>

                                    <div
                                        x-bind:class="currentScreen.options_display === 'icon_only' ? 'grid grid-cols-2 gap-2' : 'space-y-2'"
                                    >
                                        <template x-for="option in currentScreen.options" :key="option.key">
                                            <div
                                                class="min-w-0 space-y-2"
                                                x-bind:class="currentScreen.options_display === 'icon_only' && currentScreen.type === 'single_choice_with_number' && isChosen(option.key) ? 'col-span-full' : ''"
                                            >
                                                <label
                                                    class="flex cursor-pointer items-center gap-2.5 rounded-2xl border-2 p-2.5 text-left transition focus-within:ring-2 focus-within:ring-primary/30"
                                                    x-bind:class="(isChosen(option.key) ? 'border-primary bg-primary/5' : 'border-border bg-surface') + ' ' + (shouldStackOption(option) ? 'flex-col justify-center text-center' : '')"
                                                >
                                                    <template x-if="currentScreen.type === 'single_choice' || currentScreen.type === 'single_choice_with_number'">
                                                        <input
                                                            type="radio"
                                                            x-bind:name="'sim-choice-' + currentScreen.id"
                                                            x-bind:value="option.key"
                                                            x-bind:checked="isChosen(option.key)"
                                                            x-on:change="chooseSingle(option.key)"
                                                            class="sr-only"
                                                        >
                                                    </template>
                                                    <template x-if="currentScreen.type === 'multiple_choice'">
                                                        <input
                                                            type="checkbox"
                                                            x-bind:value="option.key"
                                                            x-bind:checked="isChosen(option.key)"
                                                            x-on:change="toggleMulti(option.key)"
                                                            class="sr-only"
                                                        >
                                                    </template>

                                                    <template x-if="showOptionMedia(option)">
                                                        <span class="shrink-0">
                                                            <template x-if="option.image_url">
                                                                <img
                                                                    x-bind:src="option.image_url"
                                                                    alt=""
                                                                    class="h-10 w-10 rounded-xl object-cover"
                                                                >
                                                            </template>
                                                            <template x-if="! option.image_url">
                                                                <span
                                                                    class="flex h-10 w-10 items-center justify-center rounded-xl bg-background text-lg text-primary"
                                                                    aria-hidden="true"
                                                                    x-text="iconSymbol(option.icon)"
                                                                ></span>
                                                            </template>
                                                        </span>
                                                    </template>

                                                    <template x-if="showOptionLabel(option) && ! shouldStackOption(option)">
                                                        <span class="min-w-0 flex-1 break-words text-sm font-medium text-text" x-text="option.label"></span>
                                                    </template>
                                                    <template x-if="shouldStackOption(option)">
                                                        <span class="sr-only" x-text="option.label"></span>
                                                    </template>
                                                </label>

                                                <template x-if="currentScreen.type === 'single_choice_with_number' && isChosen(option.key)">
                                                    <div class="rounded-2xl border border-primary/25 bg-primary/5 p-3">
                                                        <label
                                                            x-bind:for="'sim-choice-number-' + currentScreen.id"
                                                            class="mb-1.5 block text-[11px] font-semibold text-text"
                                                            x-text="'Valor para ' + option.label"
                                                        ></label>
                                                        <input
                                                            x-ref="choiceNumberInput"
                                                            x-bind:id="'sim-choice-number-' + currentScreen.id"
                                                            type="number"
                                                            step="any"
                                                            inputmode="decimal"
                                                            placeholder="Escribe un valor"
                                                            x-bind:min="currentScreen.min ?? null"
                                                            x-bind:max="currentScreen.max ?? null"
                                                            x-bind:value="choiceNumberValue()"
                                                            x-on:input="setChoiceNumber($event.target.value)"
                                                            x-on:keydown.enter.prevent="validateChoiceNumberAnswer()"
                                                            class="block w-full rounded-2xl border border-border bg-surface px-3 py-2.5 text-sm text-text placeholder:text-text/40 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                                                        >
                                                        <p
                                                            x-show="numberHint() !== ''"
                                                            x-text="numberHint()"
                                                            class="mt-2 text-[11px] text-text/50"
                                                        ></p>
                                                        <p
                                                            x-show="validationError !== ''"
                                                            x-text="validationError"
                                                            role="alert"
                                                            class="mt-2 rounded-xl border border-danger/20 bg-danger/10 p-2 text-[11px] font-medium leading-relaxed text-danger"
                                                        ></p>
                                                    </div>
                                                </template>
                                            </div>
                                        </template>
                                    </div>

                                </div>
                            </template>

                            <template x-if="currentScreen.type === 'list_with_quantities'">
                                <div>
                                    <p
                                        x-show="currentScreen.catalog_id !== null && currentScreen.catalog_id !== undefined"
                                        class="mb-2 text-[10px] font-medium text-text/45"
                                        x-text="'Opciones de la lista' + (currentScreen.catalog_name ? ' «' + currentScreen.catalog_name + '»' : '')"
                                    ></p>

                                    <template x-if="currentScreen.options.length === 0">
                                        <div class="rounded-2xl border border-dashed border-border bg-background/40 px-4 py-6 text-center text-xs leading-relaxed text-text/55">
                                            Esta pantalla no tiene opciones para responder.
                                        </div>
                                    </template>

                                    <div class="space-y-2">
                                        <template x-for="option in currentScreen.options" :key="option.key">
                                            <div class="flex items-center gap-2.5 rounded-2xl border-2 border-border bg-surface p-2.5">
                                                <template x-if="option.image_url || option.icon">
                                                    <span class="shrink-0">
                                                        <template x-if="option.image_url">
                                                            <img
                                                                x-bind:src="option.image_url"
                                                                alt=""
                                                                class="h-10 w-10 rounded-xl object-cover"
                                                            >
                                                        </template>
                                                        <template x-if="! option.image_url">
                                                            <span
                                                                class="flex h-10 w-10 items-center justify-center rounded-xl bg-background text-lg text-primary"
                                                                aria-hidden="true"
                                                                x-text="iconSymbol(option.icon)"
                                                            ></span>
                                                        </template>
                                                    </span>
                                                </template>

                                                <span class="min-w-0 flex-1 break-words text-sm font-medium text-text" x-text="option.label"></span>

                                                <label class="shrink-0">
                                                    <span class="sr-only" x-text="'Cantidad para ' + option.label"></span>
                                                    <input
                                                        type="number"
                                                        min="0"
                                                        step="1"
                                                        inputmode="numeric"
                                                        x-bind:value="quantityValue(option.key)"
                                                        x-on:input="setQuantity(option.key, $event.target.value)"
                                                        class="w-20 rounded-2xl border border-border bg-surface px-3 py-2 text-right text-sm font-semibold text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                                                    >
                                                </label>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </template>

                            <template x-if="currentScreen.type === 'number'">
                                <div>
                                    <label x-bind:for="'sim-number-' + currentScreen.id" class="sr-only">Respuesta numérica</label>
                                    <input
                                        x-bind:id="'sim-number-' + currentScreen.id"
                                        type="number"
                                        step="any"
                                        inputmode="decimal"
                                        placeholder="Escribe un número"
                                        x-model="answers[currentScreen.id]"
                                        x-bind:min="currentScreen.min ?? null"
                                        x-bind:max="currentScreen.max ?? null"
                                        class="block w-full rounded-2xl border border-border bg-surface px-4 py-3 text-sm text-text placeholder:text-text/40 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                                    >
                                    <p
                                        x-show="numberHint() !== ''"
                                        x-text="numberHint()"
                                        class="mt-2 text-[11px] text-text/50"
                                    ></p>
                                </div>
                            </template>

                            <template x-if="currentScreen.type === 'text'">
                                <div>
                                    <label x-bind:for="'sim-text-' + currentScreen.id" class="sr-only">Respuesta de texto</label>
                                    <textarea
                                        x-bind:id="'sim-text-' + currentScreen.id"
                                        rows="4"
                                        placeholder="Escribe aquí tu respuesta o nota"
                                        x-model="answers[currentScreen.id]"
                                        class="block w-full resize-none rounded-2xl border border-border bg-surface px-4 py-3 text-sm text-text placeholder:text-text/40 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                                    ></textarea>
                                </div>
                            </template>

                            <template x-if="currentScreen.type === 'date'">
                                <div>
                                    <label x-bind:for="'sim-date-' + currentScreen.id" class="mb-1.5 block text-xs font-medium text-text">Fecha</label>
                                    <input
                                        x-bind:id="'sim-date-' + currentScreen.id"
                                        type="date"
                                        x-model="answers[currentScreen.id]"
                                        class="block w-full rounded-2xl border border-border bg-surface px-4 py-3 text-sm text-text focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                                    >
                                </div>
                            </template>

                            <template x-if="currentScreen.type === 'photo'">
                                <div>
                                    <div x-show="photoCount() > 0" class="mb-3 grid grid-cols-3 gap-2">
                                        <template x-for="photoIndex in photoIndexes()" :key="photoIndex">
                                            <div class="flex aspect-square items-center justify-center rounded-xl border border-border bg-background text-[11px] font-semibold text-primary">
                                                Foto <span class="ml-1" x-text="photoIndex"></span>
                                            </div>
                                        </template>
                                    </div>

                                    <div class="rounded-2xl border-2 border-dashed border-border bg-background/40 px-4 py-5 text-center">
                                        <span class="mx-auto flex h-10 w-10 items-center justify-center rounded-2xl bg-surface text-primary shadow-soft-sm" aria-hidden="true">
                                            <x-form-icon name="camera" class="h-5 w-5" />
                                        </span>
                                        <p class="mt-2 text-xs font-semibold text-text" x-text="photoCount() + ' de ' + maxPhotos() + ' ' + (maxPhotos() === 1 ? 'foto' : 'fotos')"></p>
                                        <p class="mt-1 text-[11px] leading-relaxed text-text/55">Las fotos de prueba no se guardan.</p>
                                        <div class="mt-2.5 flex flex-wrap justify-center gap-2">
                                            <button
                                                x-show="currentScreen?.type !== 'save'"
                                                type="button"
                                                x-on:click="addPhoto()"
                                                x-bind:disabled="photoCount() >= maxPhotos()"
                                                class="rounded-full bg-primary px-3 py-1.5 text-[11px] font-semibold text-white transition hover:bg-primary-light disabled:cursor-not-allowed disabled:opacity-40 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
                                            >
                                                Agregar foto
                                            </button>
                                            <button
                                                type="button"
                                                x-show="photoCount() > 0"
                                                x-on:click="removePhoto()"
                                                class="rounded-full border border-border bg-surface px-3 py-1.5 text-[11px] font-semibold text-text/70 transition hover:bg-background focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
                                            >
                                                Quitar última
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <p
                            x-show="validationError !== ''"
                            x-text="validationError"
                            role="alert"
                            class="mt-3 rounded-xl border border-danger/20 bg-danger/10 p-2.5 text-xs font-medium leading-relaxed text-danger"
                        ></p>
                    </div>
                </template>
            </div>

            <div x-show="! completed" class="flex items-center justify-between gap-2 border-t border-border bg-surface px-4 py-3 text-[11px] font-semibold">
                <button
                    type="button"
                    x-on:click="back()"
                    x-bind:disabled="historyLength === 0"
                    class="rounded-full px-3 py-1.5 text-text/60 transition hover:bg-background hover:text-text disabled:cursor-not-allowed disabled:opacity-30 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
                >
                    Atrás
                </button>
                <button
                    type="button"
                    x-on:click="next()"
                    class="rounded-full bg-primary px-4 py-2 text-white transition hover:bg-primary-light focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
                    x-text="currentScreen?.type === 'start' ? 'Comenzar' : 'Siguiente'"
                ></button>
            </div>
        </div>
    </div>

    <div x-show="visitedReturnPoints.length > 0" x-cloak class="mt-3 rounded-2xl border border-border bg-background/40 p-3">
        <p class="text-xs font-semibold text-text">Puntos de retorno visitados</p>
        <p class="mt-1 text-[11px] leading-relaxed text-text/55">
            Puedes volver a estas pantallas sin perder las respuestas anteriores.
        </p>
        <div class="mt-2 flex flex-wrap gap-1.5">
            <template x-for="point in visitedReturnPoints" :key="point.id">
                <button
                    type="button"
                    x-on:click="returnTo(point.id)"
                    x-bind:disabled="currentScreenId === point.id"
                    class="rounded-full border border-border bg-surface px-2.5 py-1 text-[11px] font-semibold text-primary transition hover:bg-accent/40 disabled:cursor-not-allowed disabled:opacity-40 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
                    x-text="'Volver a «' + point.title + '»'"
                ></button>
            </template>
        </div>
    </div>

    <p class="mt-3 text-[11px] leading-relaxed text-text/50">
        Los datos que escribas aquí son solo de prueba y no se guardan.
    </p>
</div>
