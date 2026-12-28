@php
    $issueScreenIds = [];

    foreach ($flowIssues as $flowIssue) {
        if (! empty($flowIssue['screen_id'])) {
            $issueScreenIds[(int) $flowIssue['screen_id']] = true;
        }
    }
@endphp

<div
    x-data="{
        draggingId: null,
        overId: null,
        dropAfter: false,
        startDrag(id, event) {
            if (event.currentTarget.dataset.fixed === 'true') {
                event.preventDefault();
                return;
            }
            this.draggingId = id;
            event.dataTransfer.effectAllowed = 'move';
            try { event.dataTransfer.setData('text/plain', String(id)); } catch (error) {}
        },
        dragOver(id, event) {
            if (this.draggingId === null || event.currentTarget.dataset.fixed === 'true' || id === this.draggingId) {
                this.overId = null;
                return;
            }
            const draggedElement = Array.from(this.$root.querySelectorAll('[data-screen-item]'))
                .find((element) => Number(element.dataset.screenId) === this.draggingId) || null;
            const targetFlow = event.currentTarget.dataset.flowKey || 'main';
            if (! draggedElement || draggedElement.dataset.flowKey !== targetFlow) {
                this.overId = null;
                return;
            }
            event.preventDefault();
            const rect = event.currentTarget.getBoundingClientRect();
            this.overId = id;
            this.dropAfter = event.clientY > rect.top + (rect.height / 2);
            if (event.dataTransfer) { event.dataTransfer.dropEffect = 'move'; }
        },
        dragLeave(id) {
            if (this.overId === id) { this.overId = null; }
        },
        dropOn(id, event) {
            event.preventDefault();
            const draggedId = this.draggingId;
            const startId = Number(this.$root.dataset.startScreenId);
            const dropAfter = this.dropAfter;
            const flowKey = event.currentTarget.dataset.flowKey || 'main';
            this.resetDrag();
            if (draggedId === null || id === draggedId) { return; }
            const draggedElement = Array.from(this.$root.querySelectorAll('[data-screen-item]'))
                .find((element) => Number(element.dataset.screenId) === draggedId) || null;
            if (! draggedElement || draggedElement.dataset.flowKey !== flowKey) { return; }
            const items = Array.from(this.$root.querySelectorAll('[data-screen-item]'))
                .filter((element) => (element.dataset.flowKey || 'main') === flowKey)
                .map((element) => Number(element.dataset.screenId));
            const order = items.filter((itemId) => itemId !== draggedId);
            if (order.length === 0) { return; }
            let targetIndex;
            if (flowKey === 'main' && event.currentTarget.dataset.fixed === 'true') {
                targetIndex = 2;
            } else {
                targetIndex = order.indexOf(id);
                if (targetIndex === -1) { targetIndex = order.length; }
                else if (dropAfter) { targetIndex += 1; }
            }
            if (flowKey === 'main') {
                const startPosition = order.indexOf(startId);
                if (startPosition > 0) {
                    order.splice(startPosition, 1);
                    order.unshift(startId);
                    if (id === startId) { targetIndex = 1; }
                }
            }
            order.splice(Math.max(0, Math.min(targetIndex, order.length)), 0, draggedId);
            if (flowKey === 'main') {
                const finalStart = order.indexOf(startId);
                if (finalStart > 0) {
                    order.splice(finalStart, 1);
                    order.unshift(startId);
                }
            }
            this.$wire.reorderScreens(order, flowKey);
        },
        resetDrag() { this.draggingId = null; this.overId = null; this.dropAfter = false; }
    }"
    data-start-screen-id="{{ $startScreenId }}"
    x-on:dragend="resetDrag()"
    x-on:open-add-screen-modal.window="$dispatch('open-modal', 'add-screen-modal')"
    x-on:close-add-screen-modal.window="$dispatch('close-modal', 'add-screen-modal')"
    class="space-y-5"
>
    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-primary">Constructor de formulario</p>
            <h2 class="mt-1 text-2xl font-bold tracking-tight text-text sm:text-3xl">Diseña tu formulario</h2>
            <p class="mt-2 max-w-2xl text-sm leading-relaxed text-text/65">
                Agrega una pregunta por pantalla, crea ramas en las respuestas de selección única y marca puntos de retorno.
                Recorre el formulario completo en el simulador y revisa el árbol del flujo. Los cambios se guardan automáticamente como borrador.
            </p>
        </div>

        <div
            class="inline-flex shrink-0 items-center gap-2 self-start rounded-full border border-border bg-surface px-3.5 py-2 text-xs font-semibold shadow-soft-sm"
            role="status"
            aria-live="polite"
        >
            <span wire:loading class="inline-flex items-center gap-1.5 text-primary">
                <svg class="h-3.5 w-3.5 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v3a5 5 0 0 0-5 5H4Z"></path>
                </svg>
                Guardando...
            </span>
            <span wire:loading.remove class="inline-flex items-center gap-1.5 {{ $saveError !== '' ? 'text-danger' : 'text-primary' }}">
                @if ($saveError !== '')
                    <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495ZM10 6a.75.75 0 0 1 .75.75v3.5a.75.75 0 0 1-1.5 0v-3.5A.75.75 0 0 1 10 6Zm0 9a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd" />
                    </svg>
                    <span>{{ $saveError }}</span>
                @else
                    <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
                    </svg>
                    <span>Borrador guardado</span>
                    @if ($lastSavedAt !== '')
                        <span class="font-normal text-text/45">· {{ $lastSavedAt }}</span>
                    @endif

                @endif
            </span>
        </div>
    </div>

    @if ($saveError !== '')
        <x-alert variant="danger" title="No se pudo guardar el borrador">
            Corrige los campos marcados en el editor. Los cambios anteriores siguen guardados.
        </x-alert>
    @endif

    @if ($publicationMessage !== '')
        <x-alert variant="success" title="Publicación">{{ $publicationMessage }}</x-alert>
    @endif
    @if ($errors->has('publication'))
        <x-alert variant="danger" title="No se pudo publicar">
            <ul class="list-disc pl-5">
                @foreach ($errors->get('publication') as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </x-alert>
    @endif
    <div>
        <x-button wire:click="publish" wire:confirm="¿Publicar el borrador como una nueva versión?" wire:loading.attr="disabled">
            <span wire:loading.remove wire:target="publish">Publicar</span>
            <span wire:loading wire:target="publish">Publicando...</span>
        </x-button>
        <p class="mt-2 text-sm text-text/60">La versión publicada no cambia al editar el borrador.</p>
    </div>

    <div class="grid grid-cols-1 gap-5 xl:grid-cols-[232px_minmax(0,1fr)_276px]">
        {{-- Zona 1: lista de pantallas --}}
        <section
            class="min-w-0 rounded-3xl border border-border bg-surface p-4 shadow-soft-sm sm:p-5"
            aria-labelledby="builder-screens-title"
        >
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-primary">Pantallas</p>
                    <h3 id="builder-screens-title" class="mt-1 text-base font-semibold text-text">
                        {{ $totalScreens }} {{ $totalScreens === 1 ? 'pantalla' : 'pantallas' }}
                    </h3>
                </div>
                <x-button
                    size="sm"
                    wire:click="startAddScreen"
                    wire:loading.attr="disabled"
                    wire:target="startAddScreen"
                    class="shrink-0"
                    aria-label="Agregar pantalla"
                >
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                    </svg>
                    Agregar
                </x-button>
            </div>

            <p class="mt-2 text-[11px] leading-relaxed text-text/55">
                Arrastra las pantallas para ordenar dentro de su flujo. La pantalla de inicio siempre va primero en el flujo principal.
            </p>

            <ul class="mt-4 space-y-2.5">
                @foreach ($screenRows as $row)
                    @php
                        $screen = $row['screen'];
                        $screenIsStart = $screen->isStart();
                        $screenIsFixed = $screen->isFixed();
                        $isSelected = (int) $selectedScreenId === (int) $screen->id;
                        $flowKey = (string) ($row['flow_key'] ?? $screen->flowKey());
                        $branchLabel = $row['branch_label'] ?? null;
                        $depth = (int) ($row['depth'] ?? 0);
                        $isOutside = $branchLabel === 'Fuera del flujo';
                        $canDrag = ! $screenIsFixed && ! $isOutside && (
                            $flowKey === 'main'
                            || str_starts_with($flowKey, 'option:')
                            || str_starts_with($flowKey, 'item:')
                        );
                        $canMoveUp = (bool) ($row['can_move_up'] ?? false);
                        $canMoveDown = (bool) ($row['can_move_down'] ?? false);
                        $hasIssue = isset($issueScreenIds[(int) $screen->id]);
                        $indent = min($depth * 12, 36);
                    @endphp

                    <li
                        draggable="{{ $canDrag ? 'true' : 'false' }}"
                        data-screen-item
                        data-screen-id="{{ $screen->id }}"
                        data-flow-key="{{ $flowKey }}"
                        data-fixed="{{ $screenIsFixed ? 'true' : 'false' }}"
                        wire:key="builder-screen-{{ $screen->id }}"
                        style="margin-left: {{ $indent }}px"
                        x-on:dragstart="startDrag({{ $screen->id }}, $event)"
                        x-on:dragover="dragOver({{ $screen->id }}, $event)"
                        x-on:dragleave="dragLeave({{ $screen->id }})"
                        x-on:drop="dropOn({{ $screen->id }}, $event)"
                        x-bind:class="{
                            'opacity-50': draggingId === {{ $screen->id }},
                            'ring-2 ring-primary/50': overId === {{ $screen->id }} && ! dropAfter,
                            'ring-2 ring-accent': overId === {{ $screen->id }} && dropAfter
                        }"
                        class="relative rounded-2xl border p-2.5 shadow-soft-sm transition {{ $isSelected ? 'border-primary bg-primary/5' : ($hasIssue ? 'border-warning/60 bg-warning/5 hover:border-warning' : 'border-border bg-surface hover:border-primary/30') }}"
                    >
                        <span
                            x-show="overId === {{ $screen->id }} && ! dropAfter"
                            x-cloak
                            class="pointer-events-none absolute inset-x-2 -top-1 h-1 rounded-full bg-primary"
                            aria-hidden="true"
                        ></span>
                        <span
                            x-show="overId === {{ $screen->id }} && dropAfter"
                            x-cloak
                            class="pointer-events-none absolute inset-x-2 -bottom-1 h-1 rounded-full bg-primary"
                            aria-hidden="true"
                        ></span>

                        <div class="flex items-start gap-2">
                            <span
                                class="mt-1.5 inline-flex h-6 w-4 shrink-0 items-center justify-center text-text/35 {{ $canDrag ? 'cursor-grab active:cursor-grabbing' : 'cursor-default' }}"
                                title="{{ $screenIsFixed ? 'Esta pantalla fija siempre conserva su posición' : ($canDrag ? 'Arrastrar para ordenar dentro de este flujo' : 'Esta pantalla no se puede mover') }}"
                                aria-hidden="true"
                            >
                                @if ($screenIsFixed)
                                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                        <path fill-rule="evenodd" d="M10 1a4.5 4.5 0 0 0-4.5 4.5V9H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2h-.5V5.5A4.5 4.5 0 0 0 10 1Zm3 8V5.5a3 3 0 1 0-6 0V9h6Z" clip-rule="evenodd" />
                                    </svg>
                                @else
                                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                        <path d="M7 3a1 1 0 1 1 0 2 1 1 0 0 1 0-2Zm6 0a1 1 0 1 1 0 2 1 1 0 0 1 0-2ZM7 9a1 1 0 1 1 0 2 1 1 0 0 1 0-2Zm6 0a1 1 0 1 1 0 2 1 1 0 0 1 0-2Zm-6 6a1 1 0 1 1 0 2 1 1 0 0 1 0-2Zm6 0a1 1 0 1 1 0 2 1 1 0 0 1 0-2Z" />
                                    </svg>
                                @endif
                            </span>

                            <div class="min-w-0 flex-1">
                                <button
                                    type="button"
                                    wire:click="selectScreen({{ $screen->id }})"
                                    wire:loading.attr="disabled"
                                    wire:target="selectScreen"
                                    aria-current="{{ $isSelected ? 'true' : 'false' }}"
                                    class="flex w-full items-start gap-2 rounded-xl text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 disabled:cursor-wait disabled:opacity-60"
                                >
                                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg {{ $isSelected ? 'bg-primary text-white' : 'bg-background text-primary' }}" aria-hidden="true">
                                        <x-form-icon :name="$screen->type" class="h-4 w-4" />
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        @if ($branchLabel !== null && $branchLabel !== '')
                                            <span class="mb-0.5 block truncate text-[9px] font-semibold uppercase tracking-[0.08em] text-primary/70" title="{{ $branchLabel }}">
                                                {{ $isOutside ? $branchLabel : '↳ '.$branchLabel }}
                                            </span>
                                        @endif
                                        <span class="block truncate text-xs font-semibold {{ $isSelected ? 'text-primary' : 'text-text' }}">
                                            {{ $screen->title !== '' ? $screen->title : 'Sin título' }}
                                        </span>
                                        <span class="mt-0.5 flex flex-wrap items-center gap-x-1 gap-y-0.5 text-[10px] font-medium text-text/50">
                                            <span>{{ $screen->typeLabel() }}</span>
                                            @if ($screen->isReturnPoint())
                                                <span class="rounded-full bg-primary/10 px-1.5 py-0.5 text-[9px] font-semibold text-primary">Retorno</span>
                                            @endif
                                            @if ($screen->is_required && ! $screen->isStart())
                                                <span>· Obligatoria</span>
                                            @endif
                                            @if ($hasIssue)
                                                <span class="rounded-full bg-warning/20 px-1.5 py-0.5 text-[9px] font-semibold text-text">Revisar</span>
                                            @endif
                                        </span>
                                    </span>
                                </button>

                                @if (! $screenIsFixed)
                                    <div class="mt-1.5 flex items-center justify-end gap-0.5 border-t border-border/70 pt-1.5">
                                        <button
                                            type="button"
                                            wire:click="moveScreen({{ $screen->id }}, -1)"
                                            wire:loading.attr="disabled"
                                            wire:target="moveScreen"
                                            @disabled(! $canMoveUp)
                                            class="flex h-7 w-7 items-center justify-center rounded-full text-text/55 transition hover:bg-background hover:text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 disabled:cursor-not-allowed disabled:opacity-30"
                                            aria-label="Subir pantalla {{ $screen->title }}"
                                            title="Subir pantalla"
                                        >
                                            <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                <path fill-rule="evenodd" d="M14.77 12.79a.75.75 0 0 1-1.06-.02L10 8.832l-3.71 3.938a.75.75 0 1 1-1.08-1.04l4.25-4.5a.75.75 0 0 1 1.08 0l4.25 4.5a.75.75 0 0 1-.02 1.06Z" clip-rule="evenodd" />
                                            </svg>
                                        </button>
                                        <button
                                            type="button"
                                            wire:click="moveScreen({{ $screen->id }}, 1)"
                                            wire:loading.attr="disabled"
                                            wire:target="moveScreen"
                                            @disabled(! $canMoveDown)
                                            class="flex h-7 w-7 items-center justify-center rounded-full text-text/55 transition hover:bg-background hover:text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 disabled:cursor-not-allowed disabled:opacity-30"
                                            aria-label="Bajar pantalla {{ $screen->title }}"
                                            title="Bajar pantalla"
                                        >
                                            <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.168l3.71-3.938a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd" />
                                            </svg>
                                        </button>
                                        <button
                                            type="button"
                                            wire:click="duplicateScreen({{ $screen->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="duplicateScreen"
                                            class="flex h-7 w-7 items-center justify-center rounded-full text-text/55 transition hover:bg-background hover:text-primary focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 disabled:cursor-wait disabled:opacity-30"
                                            aria-label="Duplicar pantalla {{ $screen->title }}"
                                            title="Duplicar pantalla"
                                        >
                                            <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                <path d="M7 3.5A1.5 1.5 0 0 1 8.5 2h5A1.5 1.5 0 0 1 15 3.5v9a1.5 1.5 0 0 1-1.5 1.5h-5A1.5 1.5 0 0 1 7 12.5v-9Z" />
                                                <path d="M4 6.5A1.5 1.5 0 0 1 5.5 5H6v8.5A2.5 2.5 0 0 0 8.5 16H13v.5a1.5 1.5 0 0 1-1.5 1.5h-6A1.5 1.5 0 0 1 4 16.5v-10Z" />
                                            </svg>
                                        </button>
                                        <button
                                            type="button"
                                            wire:click="deleteScreen({{ $screen->id }})"
                                            wire:confirm="¿Eliminar la pantalla «{{ $screen->title }}»? También se eliminarán sus opciones y las ramas que dependan de esta pantalla."
                                            wire:loading.attr="disabled"
                                            wire:target="deleteScreen"
                                            class="flex h-7 w-7 items-center justify-center rounded-full text-danger transition hover:bg-danger/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-danger/30 disabled:cursor-wait disabled:opacity-30"
                                            aria-label="Eliminar pantalla {{ $screen->title }}"
                                            title="Eliminar pantalla"
                                        >
                                            <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                <path fill-rule="evenodd" d="M8.75 1A2.75 2.75 0 0 0 6 3.75v.443c-.795.077-1.584.176-2.365.298a.75.75 0 1 0 .23 1.482l.149-.022.841 10.518A2.75 2.75 0 0 0 7.596 19h4.807a2.75 2.75 0 0 0 2.742-2.53l.841-10.52.149.023a.75.75 0 0 0 .23-1.482A41.03 41.03 0 0 0 14 4.193V3.75A2.75 2.75 0 0 0 11.25 1h-2.5ZM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4ZM8.58 7.72a.75.75 0 0 0-1.5.06l.3 7.5a.75.75 0 1 0 1.5-.06l-.3-7.5Zm4.34.06a.75.75 0 1 0-1.5-.06l-.3 7.5a.75.75 0 1 0 1.5.06l.3-7.5Z" clip-rule="evenodd" />
                                            </svg>
                                        </button>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>

        {{-- Zona 2: editor --}}
        <section class="min-w-0 rounded-3xl border border-border bg-surface p-4 shadow-soft-sm sm:p-6" aria-label="Editor de la pantalla seleccionada">
            @include('livewire.projects.partials.form-builder-editor')
        </section>

        {{-- Zona 3: simulador interactivo --}}
        <section class="min-w-0 rounded-3xl border border-border bg-surface p-4 shadow-soft-sm sm:p-5" aria-label="Simulador interactivo del formulario">
            @include('livewire.projects.partials.form-builder-simulator')
        </section>
    </div>

    <section
        class="rounded-3xl border border-border bg-surface p-4 shadow-soft-sm sm:p-6"
        aria-labelledby="builder-flow-tree-title"
    >
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-primary">Mapa del formulario</p>
                <h3 id="builder-flow-tree-title" class="mt-1 text-lg font-semibold text-text">Árbol del flujo</h3>
                <p class="mt-1 max-w-2xl text-xs leading-relaxed text-text/60">
                    Aquí ves el recorrido completo: el flujo principal y las ramas que salen de cada opción. Al terminar una rama se vuelve automáticamente al punto del flujo donde comenzó.
                </p>
            </div>

            @if ($flowIssues === [])
                <x-badge variant="accent">Sin problemas detectados</x-badge>
            @else
                <x-badge variant="warning">
                    {{ count($flowIssues) }} {{ count($flowIssues) === 1 ? 'aviso' : 'avisos' }}
                </x-badge>
            @endif
        </div>

        <div class="mt-5 grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,340px)]">
            <div class="min-w-0">
                @if ($flowTree === [])
                    <div class="rounded-2xl border border-dashed border-border bg-background/40 px-4 py-8 text-center text-sm leading-relaxed text-text/60">
                        Aún no hay pantallas en el flujo. Agrega la primera pantalla para empezar.
                    </div>
                @else
                    <ul class="space-y-2.5">
                        @foreach ($flowTree as $treeNode)
                            @include('livewire.projects.partials.form-builder-flow-node', [
                                'node' => $treeNode,
                                'selectedScreenId' => $selectedScreenId,
                            ])
                        @endforeach
                    </ul>
                @endif
            </div>

            <div class="min-w-0" aria-live="polite">
                <h4 class="text-sm font-semibold text-text">Diagnóstico del flujo</h4>
                <p class="mt-1 text-xs leading-relaxed text-text/55">
                    Revisamos pantallas inalcanzables, listas sin opciones y ciclos que impedirían terminar el formulario.
                </p>

                @if ($flowIssues === [])
                    <div class="mt-3 rounded-2xl border border-primary/20 bg-primary/5 p-4 text-xs leading-relaxed text-text/70">
                        Todo se ve bien: todas las pantallas se pueden alcanzar desde el inicio, las listas tienen opciones y el recorrido no tiene ciclos.
                    </div>
                @else
                    <ul class="mt-3 space-y-2.5">
                        @foreach ($flowIssues as $issue)
                            @php
                                $issueVariant = match ($issue['type']) {
                                    'cycle' => 'danger',
                                    'empty_list' => 'warning',
                                    default => 'warning',
                                };
                            @endphp
                            <li class="rounded-2xl border p-3 {{ $issueVariant === 'danger' ? 'border-danger/30 bg-danger/5' : 'border-warning/40 bg-warning/5' }}">
                                <div class="flex items-start justify-between gap-2">
                                    <p class="text-xs font-semibold text-text">{{ $issue['title'] }}</p>
                                    <span class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $issueVariant === 'danger' ? 'bg-danger/10 text-danger' : 'bg-warning/20 text-text' }}">
                                        {{ match ($issue['type']) {
                                            'cycle' => 'Ciclo',
                                            'empty_list' => 'Lista vacía',
                                            default => 'Inalcanzable',
                                        } }}
                                    </span>
                                </div>
                                <p class="mt-1.5 text-xs leading-relaxed text-text/70">{{ $issue['message'] }}</p>
                                @if (! empty($issue['screen_id']))
                                    <button
                                        type="button"
                                        wire:click="selectScreen({{ (int) $issue['screen_id'] }})"
                                        wire:loading.attr="disabled"
                                        wire:target="selectScreen"
                                        class="mt-2 rounded-full text-xs font-semibold text-primary underline-offset-2 transition hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 disabled:cursor-wait disabled:opacity-60"
                                    >
                                        Revisar pantalla
                                    </button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </section>

    <x-modal name="add-screen-modal" :title="$branchTargetLabel !== '' ? 'Agregar pantalla a una rama' : 'Agregar pantalla'" max-width="2xl">
        @if ($branchTargetLabel !== '')
            <div class="mb-4 rounded-2xl border border-primary/20 bg-primary/5 p-3.5 text-xs leading-relaxed text-text/70">
                La pantalla se agregará a la rama de la opción «{{ $branchTargetLabel }}». Al terminar esta rama, el recorrido vuelve automáticamente al flujo donde está esa opción.
            </div>
        @endif
        <p class="text-sm leading-relaxed text-text/65">
            Elige el tipo de pregunta que quieres agregar. Después podrás escribir su título, ayuda y opciones.
        </p>

        <div class="mt-5 grid gap-3 sm:grid-cols-2">
            @foreach ($addableTypeOptions as $typeKey => $typeLabel)
                <button
                    type="button"
                    wire:click="addScreen('{{ $typeKey }}')"
                    wire:loading.attr="disabled"
                    wire:target="addScreen"
                    class="flex items-start gap-3 rounded-2xl border-2 border-border bg-surface p-4 text-left transition hover:border-primary/40 hover:bg-background/50 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 disabled:cursor-wait disabled:opacity-60"
                >
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-background text-primary" aria-hidden="true">
                        <x-form-icon :name="$typeKey" class="h-5 w-5" />
                    </span>
                    <span class="min-w-0">
                        <span class="block text-sm font-semibold text-text">{{ $typeLabel }}</span>
                        <span class="mt-1 block text-xs leading-relaxed text-text/55">
                            {{ \App\Models\FormScreen::TYPE_DESCRIPTIONS[$typeKey] ?? '' }}
                        </span>
                    </span>
                </button>
            @endforeach
        </div>

        <x-slot:footer>
            <x-button variant="secondary" wire:click="cancelAddScreen" wire:loading.attr="disabled" wire:target="cancelAddScreen">
                Cancelar
            </x-button>
        </x-slot:footer>
    </x-modal>
</div>
