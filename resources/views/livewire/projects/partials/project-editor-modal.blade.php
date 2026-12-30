<x-modal name="project-edit-modal" title="Editar proyecto" max-width="3xl">
    <form wire:submit="saveProject" class="space-y-5" novalidate>
        <div class="rounded-2xl border-2 border-primary/20 bg-primary/5 p-4">
            <x-select
                name="editStatus"
                label="Estado del proyecto"
                :options="$projectStatusOptions"
                :selected="$editStatus"
                wire:model.live="editStatus"
                hint="Puedes cambiar rápidamente entre Borrador, Activo y Archivado."
                required
            />
        </div>

        <x-input
            name="editName"
            label="Nombre del proyecto"
            wire:model="editName"
            autocomplete="off"
            required
        />

        <x-textarea
            name="editDescription"
            label="Descripción"
            wire:model="editDescription"
            rows="4"
            hint="Opcional. Máximo 2000 caracteres."
        />

        <div class="grid gap-5 sm:grid-cols-2">
            <x-select
                name="editIcon"
                label="Icono"
                :options="$iconOptions"
                :selected="$editIcon"
                wire:model.live="editIcon"
                required
            />

            <div>
                <label for="edit-color" class="mb-1.5 block text-sm font-medium text-text">Color</label>
                <div class="flex items-center gap-3">
                    <input
                        id="edit-color"
                        type="color"
                        wire:model.live="editColor"
                        class="h-12 w-16 rounded-2xl border border-border bg-surface p-1"
                    >
                    <span class="text-sm font-semibold uppercase text-text">{{ $editColor }}</span>
                </div>
                @error('editColor')
                    <p class="mt-1.5 text-sm text-danger">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <x-input name="editStartDate" type="date" label="Fecha de inicio" wire:model="editStartDate" />
            <x-input name="editEndDate" type="date" label="Fecha de fin" wire:model="editEndDate" />
        </div>

        <div class="flex flex-col-reverse gap-3 border-t border-border pt-5 sm:flex-row sm:justify-end">
            <x-button type="button" variant="secondary" wire:click="closeProjectEditor">
                Cancelar
            </x-button>
            <x-button type="submit" wire:loading.attr="disabled" wire:target="saveProject">
                <span wire:loading.remove wire:target="saveProject">Guardar cambios</span>
                <span wire:loading wire:target="saveProject">Guardando...</span>
            </x-button>
        </div>
    </form>
</x-modal>
