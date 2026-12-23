<div class="flex flex-wrap items-center justify-end gap-2">
    @if ($user->trashed())
        @can('restore', $user)
            <button
                type="button"
                wire:click="restoreUser({{ $user->id }})"
                wire:loading.attr="disabled"
                wire:target="restoreUser"
                class="inline-flex items-center gap-1.5 rounded-full bg-primary px-3 py-1.5 text-xs font-semibold text-white shadow-soft-sm transition hover:bg-primary-light focus:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:cursor-wait disabled:opacity-60"
                aria-label="Restaurar a {{ $user->name }}"
            >
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M7.793 2.232a.75.75 0 0 1-.025 1.06L3.622 7.25h10.003a5.375 5.375 0 0 1 0 10.75H10.75a.75.75 0 0 1 0-1.5h2.875a3.875 3.875 0 0 0 0-7.75H3.622l4.146 3.957a.75.75 0 0 1-1.036 1.085l-5.5-5.25a.75.75 0 0 1 0-1.085l5.5-5.25a.75.75 0 0 1 1.061.025Z" clip-rule="evenodd" />
                </svg>
                <span wire:loading.remove wire:target="restoreUser">Restaurar</span>
                <span wire:loading wire:target="restoreUser">Restaurando...</span>
            </button>
        @endcan
    @else
        @can('update', $user)
            <button
                type="button"
                wire:click="openEditModal({{ $user->id }})"
                wire:loading.attr="disabled"
                wire:target="openEditModal"
                class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-semibold text-primary transition hover:bg-primary/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 disabled:cursor-wait disabled:opacity-60"
                aria-label="Editar a {{ $user->name }}"
            >
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path d="m5.433 13.917 1.262-3.155A4 4 0 0 1 7.58 9.42l6.92-6.918a2.121 2.121 0 0 1 3 3l-6.92 6.918c-.383.383-.84.685-1.343.886l-3.154 1.262a.5.5 0 0 1-.65-.65Z" />
                    <path d="M3.5 5.75c0-.69.56-1.25 1.25-1.25H10A.75.75 0 0 0 10 3H4.75A2.75 2.75 0 0 0 2 5.75v9.5A2.75 2.75 0 0 0 4.75 18h9.5A2.75 2.75 0 0 0 17 15.25V10a.75.75 0 0 0-1.5 0v5.25c0 .69-.56 1.25-1.25 1.25h-9.5c-.69 0-1.25-.56-1.25-1.25v-9.5Z" />
                </svg>
                Editar
            </button>
        @endcan

        @can('toggleActive', $user)
            @if ($user->is_active)
                <button
                    type="button"
                    wire:click="confirmToggleStatus({{ $user->id }})"
                    wire:loading.attr="disabled"
                    wire:target="confirmToggleStatus"
                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-semibold text-text/70 transition hover:bg-warning/10 hover:text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-warning/40 disabled:cursor-wait disabled:opacity-60"
                    aria-label="Desactivar a {{ $user->name }}"
                >
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M13.5 4.938a7 7 0 1 1-9.006 1.737c.202-.257.59-.218.793.039.278.352.594.672.943.954.332.269.786-.049.773-.476a5.977 5.977 0 0 1 .596-2.463c.199-.384.602-.584 1.022-.526.239.033.48.049.727.049a7.01 7.01 0 0 0 3.646-1.06c.358-.224.832-.11 1.006.263ZM9 13a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z" clip-rule="evenodd" />
                    </svg>
                    Desactivar
                </button>
            @else
                <button
                    type="button"
                    wire:click="confirmToggleStatus({{ $user->id }})"
                    wire:loading.attr="disabled"
                    wire:target="confirmToggleStatus"
                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-semibold text-primary transition hover:bg-primary/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 disabled:cursor-wait disabled:opacity-60"
                    aria-label="Activar a {{ $user->name }}"
                >
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
                    </svg>
                    Activar
                </button>
            @endif
        @endcan

        @can('delete', $user)
            <button
                type="button"
                wire:click="confirmDelete({{ $user->id }})"
                wire:loading.attr="disabled"
                wire:target="confirmDelete"
                class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-semibold text-danger transition hover:bg-danger/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-danger/30 disabled:cursor-wait disabled:opacity-60"
                aria-label="Eliminar a {{ $user->name }}"
            >
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M8.75 1A2.75 2.75 0 0 0 6 3.75v.443c-.795.077-1.584.176-2.365.298a.75.75 0 1 0 .23 1.482l.149-.022.841 10.518A2.75 2.75 0 0 0 7.596 19h4.807a2.75 2.75 0 0 0 2.742-2.53l.841-10.52.149.023a.75.75 0 0 0 .23-1.482A41.03 41.03 0 0 0 14 4.193V3.75A2.75 2.75 0 0 0 11.25 1h-2.5ZM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4ZM8.58 7.72a.75.75 0 0 0-1.5.06l.3 7.5a.75.75 0 1 0 1.5-.06l-.3-7.5Zm4.34.06a.75.75 0 1 0-1.5-.06l-.3 7.5a.75.75 0 1 0 1.5.06l.3-7.5Z" clip-rule="evenodd" />
                </svg>
                Eliminar
            </button>
        @endcan
    @endif
</div>
