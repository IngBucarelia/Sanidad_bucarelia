<div class="space-y-8">
    <div>
        <h2 class="text-2xl font-bold tracking-tight text-text sm:text-3xl">¿Quién participa?</h2>
        <p class="mt-2 text-sm leading-relaxed text-text/65 sm:text-base">
            Agrega a las personas que trabajarán contigo. Es opcional: puedes hacerlo ahora o después.
        </p>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="space-y-4">
            <div>
                <h3 class="text-base font-semibold text-text">Agregar personas</h3>
                <p class="mt-1 text-sm text-text/60">Busca por nombre o correo.</p>
            </div>

            <x-input
                name="memberSearch"
                label="Buscar persona"
                placeholder="Escribe un nombre o correo"
                hint="Solo aparecen usuarios activos. Puedes agregar a varias personas."
                wire:model.live.debounce.300ms="memberSearch"
                autocomplete="off"
            />

            <div class="rounded-2xl border border-border bg-background/40 p-2">
                @if ($availableUsers->isEmpty())
                    <p class="px-3 py-5 text-center text-sm leading-relaxed text-text/60">
                        {{ $hasMemberSearch
                            ? 'No encontramos personas con ese nombre o correo.'
                            : 'No hay más personas disponibles para agregar.' }}
                    </p>
                @else
                    <ul class="divide-y divide-border">
                        @foreach ($availableUsers as $availableUser)
                            <li
                                wire:key="available-user-{{ $availableUser->id }}"
                                class="flex flex-col gap-3 p-3 sm:flex-row sm:items-center sm:justify-between"
                            >
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-text">{{ $availableUser->name }}</p>
                                    <p class="mt-0.5 truncate text-xs text-text/55">{{ $availableUser->email }}</p>
                                </div>

                                <x-button
                                    variant="secondary"
                                    size="sm"
                                    wire:click="addMember({{ $availableUser->id }})"
                                    wire:loading.attr="disabled"
                                    wire:target="addMember"
                                    aria-label="Agregar a {{ $availableUser->name }}"
                                    class="min-h-10 w-full shrink-0 sm:w-auto"
                                >
                                    Agregar
                                </x-button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>

        <div class="space-y-4">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <h3 class="text-base font-semibold text-text">Personas agregadas</h3>
                    <p class="mt-1 text-sm text-text/60">Se agregarán al equipo. Podrás cambiar su rol después.</p>
                </div>
                <span class="shrink-0 rounded-full bg-background px-2.5 py-1 text-xs font-semibold text-text/65" aria-live="polite">
                    {{ $selectedUsers->count() }}
                </span>
            </div>

            @if ($selectedUsers->isEmpty())
                <div class="rounded-2xl border border-dashed border-border bg-background/40 px-4 py-6 text-center">
                    <p class="text-sm leading-relaxed text-text/60">
                        Todavía no has agregado a nadie. Puedes hacerlo después desde el proyecto.
                    </p>
                </div>
            @else
                <ul class="divide-y divide-border overflow-hidden rounded-2xl border border-border">
                    @foreach ($selectedUsers as $selectedUser)
                        <li
                            wire:key="selected-user-{{ $selectedUser->id }}"
                            class="flex items-center justify-between gap-3 bg-surface p-3"
                        >
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold text-text">{{ $selectedUser->name }}</p>
                                <p class="mt-0.5 truncate text-xs text-text/55">{{ $selectedUser->email }}</p>
                            </div>

                            <button
                                type="button"
                                wire:click="removeMember({{ $selectedUser->id }})"
                                wire:loading.attr="disabled"
                                wire:target="removeMember"
                                aria-label="Quitar a {{ $selectedUser->name }}"
                                class="shrink-0 rounded-full px-3 py-2 text-xs font-semibold text-danger transition hover:bg-danger/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-danger/30 disabled:opacity-50"
                            >
                                Quitar
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>

    <div class="rounded-3xl border border-border bg-background/40 p-5 sm:p-6">
        <h3 class="text-base font-semibold text-text">Resumen antes de crear</h3>
        <p class="mt-1 text-sm text-text/60">
            Revisa que todo esté bien. Puedes volver atrás para cambiar cualquier dato.
        </p>

        <div class="mt-4 flex items-start gap-4">
            <span
                class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl text-white shadow-soft-sm"
                style="background-color: {{ $previewColor }}"
                aria-hidden="true"
            >
                <x-project-icon :name="$previewIcon" class="h-6 w-6" />
            </span>

            <div class="min-w-0">
                <p class="text-base font-bold text-text">{{ $name !== '' ? $name : 'Proyecto sin nombre' }}</p>
                <p class="mt-1 whitespace-pre-line text-sm leading-relaxed text-text/65">
                    {{ $description !== '' ? $description : 'Sin descripción.' }}
                </p>
            </div>
        </div>

        <dl class="mt-5 grid gap-3 sm:grid-cols-3">
            <div class="rounded-2xl bg-surface p-3">
                <dt class="text-xs font-medium uppercase tracking-wide text-text/50">Icono</dt>
                <dd class="mt-1 text-sm font-semibold text-text">{{ $iconOptions[$previewIcon] ?? 'Carpeta' }}</dd>
            </div>

            <div class="rounded-2xl bg-surface p-3">
                <dt class="text-xs font-medium uppercase tracking-wide text-text/50">Color</dt>
                <dd class="mt-1 flex items-center gap-2 text-sm font-semibold text-text">
                    <span class="h-4 w-4 shrink-0 rounded-full" style="background-color: {{ $previewColor }}" aria-hidden="true"></span>
                    {{ $colorOptions[$previewColor] ?? 'Verde bosque' }}
                </dd>
            </div>

            <div class="rounded-2xl bg-surface p-3">
                <dt class="text-xs font-medium uppercase tracking-wide text-text/50">Equipo</dt>
                <dd class="mt-1 text-sm font-semibold text-text">
                    {{ $selectedUsers->count() + 1 }}
                    {{ $selectedUsers->count() === 0 ? 'persona (tú)' : 'personas' }}
                </dd>
            </div>
        </dl>

        <p class="mt-4 text-xs leading-relaxed text-text/55">
            Tú serás el coordinador del proyecto. Si eliges «Guardar como borrador», podrás terminarlo después desde la edición del proyecto.
        </p>
    </div>
</div>
