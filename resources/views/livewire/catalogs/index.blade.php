<div
    x-data="{}"
    x-on:open-catalog-form.window="$dispatch('open-modal', 'catalog-form')"
    x-on:close-catalog-form.window="$dispatch('close-modal', 'catalog-form')"
    class="space-y-6"
>
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="max-w-2xl">
            <p class="text-sm font-semibold uppercase tracking-[0.18em] text-primary">Administración</p>
            <h2 class="mt-1 text-2xl font-bold tracking-tight text-text sm:text-3xl">Catálogos</h2>
            <p class="mt-2 text-sm leading-relaxed text-text/65">
                Crea listas reutilizables para tu empresa, como lotes, trabajadores o plagas, e impórtalas desde un archivo CSV.
            </p>
        </div>

        @can('create', \App\Models\Catalog::class)
            <x-button wire:click="openCreateModal" wire:loading.attr="disabled" wire:target="openCreateModal">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                </svg>
                Nueva lista
            </x-button>
        @endcan
    </div>

    @if ($feedbackMessage !== '')
        <x-alert
            wire:key="catalog-feedback-{{ $feedbackKey }}"
            :variant="$feedbackType === 'error' ? 'danger' : 'success'"
            :title="$feedbackType === 'error' ? 'No se pudo completar la acción' : 'Operación exitosa'"
            dismissible
        >
            {{ $feedbackMessage }}
        </x-alert>
    @endif

    <x-card padding="p-5 sm:p-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div class="w-full sm:max-w-sm">
                <x-input
                    name="catalogSearch"
                    label="Buscar lista"
                    placeholder="Escribe el nombre de una lista"
                    wire:model.live.debounce.300ms="search"
                    autocomplete="off"
                />
            </div>

            @if ($hasSearch)
                <x-button variant="secondary" size="sm" wire:click="$set('search', '')">
                    Limpiar búsqueda
                </x-button>
            @endif
        </div>
    </x-card>

    @if ($catalogs->isEmpty())
        <div class="rounded-3xl border border-dashed border-border bg-surface px-6 py-14 text-center shadow-soft-sm">
            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-background text-primary" aria-hidden="true">
                <x-form-icon name="clipboard" class="h-7 w-7" />
            </span>
            <h3 class="mt-4 text-lg font-semibold text-text">
                {{ $hasSearch ? 'No encontramos listas con esa búsqueda' : 'Aún no hay listas reutilizables' }}
            </h3>
            <p class="mx-auto mt-2 max-w-md text-sm leading-relaxed text-text/60">
                {{ $hasSearch ? 'Prueba con otro nombre o limpia la búsqueda.' : 'Crea una lista para usarla en las preguntas de selección de tus formularios.' }}
            </p>
        </div>
    @else
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($catalogs as $catalog)
                <article
                    wire:key="catalog-card-{{ $catalog->id }}"
                    class="flex flex-col rounded-3xl border border-border bg-surface p-5 shadow-soft-sm"
                >
                    <div class="flex items-start justify-between gap-3">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-background text-primary" aria-hidden="true">
                            <x-form-icon name="clipboard" class="h-5 w-5" />
                        </span>
                        <x-badge variant="neutral">
                            {{ $catalog->items_count }} {{ $catalog->items_count === 1 ? 'elemento' : 'elementos' }}
                        </x-badge>
                    </div>

                    <h3 class="mt-4 break-words text-lg font-semibold text-text">{{ $catalog->name }}</h3>
                    <p class="mt-1 text-xs text-text/55">
                        Actualizada {{ $catalog->updated_at?->locale('es')->translatedFormat('d \d\e F \d\e Y') ?? 'sin fecha' }}
                    </p>

                    <div class="mt-5 flex flex-wrap items-center gap-2 border-t border-border pt-4">
                        @can('view', $catalog)
                            <x-button href="{{ route('catalogs.show', $catalog) }}" wire:navigate size="sm">
                                Abrir lista
                            </x-button>
                        @endcan
                        @can('update', $catalog)
                            <x-button
                                variant="secondary"
                                size="sm"
                                wire:click="openEditModal({{ $catalog->id }})"
                                wire:loading.attr="disabled"
                                wire:target="openEditModal"
                            >
                                Editar
                            </x-button>
                        @endcan
                        @can('delete', $catalog)
                            <button
                                type="button"
                                wire:click="deleteCatalog({{ $catalog->id }})"
                                wire:confirm="¿Eliminar la lista «{{ $catalog->name }}»? También se eliminarán las ramas asociadas a sus elementos. Esta acción no se puede deshacer."
                                wire:loading.attr="disabled"
                                wire:target="deleteCatalog"
                                class="rounded-full px-3 py-1.5 text-xs font-semibold text-danger transition hover:bg-danger/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-danger/30 disabled:cursor-wait disabled:opacity-60"
                                aria-label="Eliminar la lista {{ $catalog->name }}"
                            >
                                Eliminar
                            </button>
                        @endcan
                    </div>
                </article>
            @endforeach
        </div>

        @include('livewire.catalogs.partials.pagination', ['paginator' => $catalogs])
    @endif

    <x-modal
        name="catalog-form"
        :title="$editingCatalogId !== null ? 'Editar lista' : 'Nueva lista reutilizable'"
        max-width="lg"
    >
        <form id="catalog-form" wire:submit="save" class="space-y-5" novalidate>
            <x-input
                name="name"
                label="Nombre de la lista"
                placeholder="Ej. Lotes, Trabajadores o Plagas"
                hint="Usa un nombre corto y fácil de reconocer."
                wire:model="name"
                required
                autocomplete="off"
            />
        </form>

        <x-slot:footer>
            <x-button
                variant="secondary"
                wire:click="closeForm"
                wire:loading.attr="disabled"
                wire:target="closeForm"
            >
                Cancelar
            </x-button>
            <x-button type="submit" form="catalog-form" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">{{ $editingCatalogId !== null ? 'Guardar cambios' : 'Crear lista' }}</span>
                <span wire:loading wire:target="save">Guardando...</span>
            </x-button>
        </x-slot:footer>
    </x-modal>
</div>
