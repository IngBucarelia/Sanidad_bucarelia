<div class="space-y-6">
    <div class="flex flex-col gap-5 lg:flex-row lg:items-start lg:justify-between">
        <div class="min-w-0">
            <a
                href="{{ route('catalogs.index') }}"
                wire:navigate
                class="inline-flex items-center gap-2 rounded-full text-sm font-semibold text-primary transition hover:text-primary-light focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
            >
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M17 10a.75.75 0 0 1-.75.75H5.612l4.158 3.96a.75.75 0 1 1-1.04 1.08l-5.5-5.25a.75.75 0 0 1 0-1.08l5.5-5.25a.75.75 0 1 1 1.04 1.08L5.612 9.25H16.25A.75.75 0 0 1 17 10Z" clip-rule="evenodd" />
                </svg>
                Volver a catálogos
            </a>

            <div class="mt-4 flex flex-wrap items-center gap-3">
                <h2 class="break-words text-2xl font-bold tracking-tight text-text sm:text-3xl">{{ $catalog->name }}</h2>
                <x-badge variant="neutral">
                    {{ $items->count() }} {{ $items->count() === 1 ? 'elemento' : 'elementos' }}
                </x-badge>
            </div>
            <p class="mt-2 max-w-2xl text-sm leading-relaxed text-text/65">
                Administra los elementos de esta lista. Las pantallas de selección que la usen mostrarán estos elementos como opciones.
            </p>
        </div>

        @if ($canManage)
            <div class="flex flex-wrap items-center gap-2 lg:justify-end">
                <x-button
                    variant="secondary"
                    wire:click="openImport"
                    wire:loading.attr="disabled"
                    wire:target="openImport"
                >
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path d="M9.25 13.25a.75.75 0 0 0 1.5 0V4.636l2.955 3.129a.75.75 0 0 0 1.09-1.03l-4.25-4.5a.75.75 0 0 0-1.09 0l-4.25 4.5a.75.75 0 1 0 1.09 1.03L9.25 4.636v8.614ZM3.5 12.75a.75.75 0 0 0-1.5 0v2.5A2.75 2.75 0 0 0 4.75 18h10.5A2.75 2.75 0 0 0 18 15.25v-2.5a.75.75 0 0 0-1.5 0v2.5c0 .69-.56 1.25-1.25 1.25H4.75c-.69 0-1.25-.56-1.25-1.25v-2.5Z" />
                    </svg>
                    Importar CSV
                </x-button>
            </div>
        @endif
    </div>

    @if ($feedbackMessage !== '')
        <x-alert
            wire:key="catalog-show-feedback-{{ $feedbackKey }}"
            :variant="$feedbackType === 'error' ? 'danger' : 'success'"
            :title="$feedbackType === 'error' ? 'No se pudo completar la acción' : 'Operación exitosa'"
            dismissible
        >
            {{ $feedbackMessage }}
        </x-alert>
    @endif

    @if ($showImport && $canManage)
        <section class="rounded-3xl border border-border bg-surface p-5 shadow-soft-sm sm:p-6" aria-labelledby="catalog-import-title">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h3 id="catalog-import-title" class="text-lg font-semibold text-text">Importar lista desde CSV</h3>
                    <p class="mt-1 text-sm leading-relaxed text-text/60">
                        Sube un archivo <strong class="font-semibold text-text">.csv</strong> con una sola columna: un elemento por fila.
                        La primera fila puede ser el encabezado «nombre». Se aceptan coma, punto y coma o tabulación como separador.
                    </p>
                </div>
                <button
                    type="button"
                    wire:click="closeImport"
                    class="self-start rounded-full px-3 py-1.5 text-xs font-semibold text-text/60 transition hover:bg-background hover:text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
                >
                    Cerrar
                </button>
            </div>

            <div class="mt-5 rounded-2xl border border-dashed border-border bg-background/40 p-4">
                <label for="catalog-csv-file" class="block text-sm font-medium text-text">Archivo CSV</label>
                <p class="mt-1 text-xs leading-relaxed text-text/55">
                    Máximo 1 MB y 1000 filas. Ejemplo: <span class="font-mono text-text/70">nombre</span>, luego un elemento por línea.
                </p>
                <input
                    id="catalog-csv-file"
                    type="file"
                    accept=".csv,text/csv"
                    wire:model="csvFile"
                    class="mt-3 block w-full cursor-pointer rounded-2xl border border-border bg-surface text-sm text-text file:mr-4 file:border-0 file:bg-background file:px-4 file:py-2.5 file:text-sm file:font-semibold file:text-primary hover:file:bg-accent/50 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
                >

                <p class="mt-2 text-xs text-text/55" wire:loading wire:target="csvFile">Leyendo archivo...</p>

                @error('csvFile')
                    <p class="mt-2 text-sm text-danger" role="alert">{{ $message }}</p>
                @enderror
            </div>

            @if (count($importRows) > 0)
                <div class="mt-5 space-y-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <x-badge variant="accent">{{ $validImportCount }} {{ $validImportCount === 1 ? 'elemento listo' : 'elementos listos' }} para importar</x-badge>
                        @if ($invalidImportCount > 0)
                            <x-badge variant="danger">{{ $invalidImportCount }} con errores</x-badge>
                        @endif
                    </div>

                    <div class="max-h-96 overflow-y-auto rounded-2xl border border-border">
                        <table class="min-w-full divide-y divide-border text-left text-sm">
                            <thead class="sticky top-0 bg-background/95 backdrop-blur">
                                <tr>
                                    <th scope="col" class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-text/55">Fila</th>
                                    <th scope="col" class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-text/55">Elemento</th>
                                    <th scope="col" class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-text/55">Estado</th>
                                    <th scope="col" class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-text/55">Detalle</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border bg-surface">
                                @foreach ($importRows as $row)
                                    <tr wire:key="import-row-{{ $row['line'] }}" class="{{ $row['valid'] ? '' : 'bg-danger/5' }}">
                                        <td class="whitespace-nowrap px-4 py-3 text-xs font-semibold text-text/55">{{ $row['line'] }}</td>
                                        <td class="max-w-xs break-words px-4 py-3 font-medium text-text">
                                            {{ $row['label'] !== '' ? $row['label'] : '(sin texto)' }}
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3">
                                            @if ($row['valid'])
                                                <x-badge variant="accent">Listo</x-badge>
                                            @else
                                                <x-badge variant="danger">Error</x-badge>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-xs leading-relaxed {{ $row['valid'] ? 'text-text/55' : 'text-danger' }}">
                                            {{ $row['valid'] ? 'Se importará en la lista.' : $row['error'] }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <p class="text-xs leading-relaxed text-text/55">
                            Las filas con errores no se importarán. Puedes corregir el archivo y volver a subirlo.
                        </p>
                        <div class="flex flex-col-reverse gap-2 sm:flex-row">
                            <x-button variant="secondary" wire:click="closeImport">
                                Cancelar
                            </x-button>
                            <x-button
                                wire:click="confirmImport"
                                wire:loading.attr="disabled"
                                wire:target="confirmImport"
                                :disabled="$validImportCount === 0"
                            >
                                <span wire:loading.remove wire:target="confirmImport">
                                    Importar {{ $validImportCount }} {{ $validImportCount === 1 ? 'elemento' : 'elementos' }}
                                </span>
                                <span wire:loading wire:target="confirmImport">Importando...</span>
                            </x-button>
                        </div>
                    </div>
                </div>
            @endif
        </section>
    @endif

    <x-card title="Elementos de la lista" :subtitle="$catalog->name" padding="p-5 sm:p-6">
        @if ($canManage)
            <form wire:submit="addItem" class="mb-6 rounded-2xl border border-border bg-background/40 p-4 sm:p-5" novalidate>
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start">
                    <div class="min-w-0 flex-1">
                        <x-input
                            id="new-item-label"
                            name="newItemLabel"
                            label="Agregar elemento"
                            placeholder="Ej. Lote 1 o Gorgojo"
                            hint="Escribe el texto tal como quieres que aparezca en la lista."
                            wire:model="newItemLabel"
                            autocomplete="off"
                        />
                    </div>
                    <div class="sm:pt-6">
                        <x-button type="submit" class="w-full sm:w-auto" wire:loading.attr="disabled" wire:target="addItem">
                            <span wire:loading.remove wire:target="addItem">Agregar</span>
                            <span wire:loading wire:target="addItem">Agregando...</span>
                        </x-button>
                    </div>
                </div>
            </form>
        @endif

        @if ($items->isEmpty())
            <div class="rounded-2xl border border-dashed border-border bg-background/40 px-6 py-12 text-center">
                <h4 class="text-sm font-semibold text-text">Esta lista aún no tiene elementos</h4>
                <p class="mx-auto mt-1 max-w-md text-sm text-text/60">
                    Agrega elementos uno por uno o impórtalos desde un archivo CSV.
                </p>
            </div>
        @else
            <ul class="divide-y divide-border overflow-hidden rounded-2xl border border-border">
                @foreach ($items as $item)
                    <li wire:key="catalog-item-{{ $item->id }}" class="bg-surface p-4 sm:px-5">
                        @if ($editingItemId === $item->id)
                            <form wire:submit="updateItem" class="flex flex-col gap-3 sm:flex-row sm:items-start" novalidate>
                                <div class="min-w-0 flex-1">
                                    <x-input
                                        id="editing-item-{{ $item->id }}"
                                        name="editingItemLabel"
                                        label="Editar elemento"
                                        wire:model="editingItemLabel"
                                        autocomplete="off"
                                    />
                                </div>
                                <div class="flex flex-wrap gap-2 sm:pt-6">
                                    <x-button type="submit" size="sm" wire:loading.attr="disabled" wire:target="updateItem">
                                        <span wire:loading.remove wire:target="updateItem">Guardar</span>
                                        <span wire:loading wire:target="updateItem">Guardando...</span>
                                    </x-button>
                                    <x-button variant="secondary" size="sm" wire:click="cancelEditItem">
                                        Cancelar
                                    </x-button>
                                </div>
                            </form>
                        @else
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <p class="min-w-0 break-words text-sm font-medium text-text">{{ $item->label }}</p>

                                @if ($canManage)
                                    <div class="flex flex-wrap items-center gap-2 sm:justify-end">
                                        <button
                                            type="button"
                                            wire:click="startEditItem({{ $item->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="startEditItem"
                                            class="rounded-full px-3 py-1.5 text-xs font-semibold text-primary transition hover:bg-primary/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 disabled:cursor-wait disabled:opacity-60"
                                            aria-label="Editar {{ $item->label }}"
                                        >
                                            Editar
                                        </button>
                                        <button
                                            type="button"
                                            wire:click="deleteItem({{ $item->id }})"
                                            wire:confirm="¿Eliminar «{{ $item->label }}» de esta lista? También se eliminarán las ramas asociadas a este elemento."
                                            wire:loading.attr="disabled"
                                            wire:target="deleteItem"
                                            class="rounded-full px-3 py-1.5 text-xs font-semibold text-danger transition hover:bg-danger/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-danger/30 disabled:cursor-wait disabled:opacity-60"
                                            aria-label="Eliminar {{ $item->label }}"
                                        >
                                            Eliminar
                                        </button>
                                    </div>
                                @endif
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>
</div>
