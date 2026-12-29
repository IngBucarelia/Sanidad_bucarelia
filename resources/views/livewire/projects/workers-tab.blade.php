<div class="space-y-6">
    @if ($feedbackMessage !== '')
        <x-alert
            wire:key="project-workers-feedback-{{ $feedbackKey }}"
            :variant="$feedbackType === 'error' ? 'danger' : 'success'"
            title="Catálogo de trabajadores"
            dismissible
        >
            {{ $feedbackMessage }}
        </x-alert>
    @endif

    <div class="grid gap-5 xl:grid-cols-2">
        <section class="rounded-3xl border border-border bg-surface p-5 sm:p-6">
            <h3 class="text-base font-semibold text-text">Agregar trabajador</h3>
            <p class="mt-1 text-xs leading-relaxed text-text/55">La cédula es única y se conserva en el catálogo global; aquí queda asignada al proyecto.</p>

            <form wire:submit="addWorker" class="mt-4 grid gap-4 sm:grid-cols-2" novalidate>
                <x-input
                    id="worker-document"
                    name="documentNumber"
                    label="Cédula"
                    inputmode="numeric"
                    autocomplete="off"
                    placeholder="Ej. 1030123456"
                    wire:model="documentNumber"
                />
                <x-input
                    id="worker-name"
                    name="workerName"
                    label="Nombre"
                    autocomplete="off"
                    placeholder="Nombre completo"
                    wire:model="workerName"
                />
                <div class="sm:col-span-2">
                    <x-button type="submit" wire:loading.attr="disabled" wire:target="addWorker">
                        <span wire:loading.remove wire:target="addWorker">Agregar trabajador</span>
                        <span wire:loading wire:target="addWorker">Agregando...</span>
                    </x-button>
                </div>
            </form>
        </section>

        <section class="rounded-3xl border border-primary/20 bg-primary/5 p-5 sm:p-6">
            <h3 class="text-base font-semibold text-text">Importar catálogo CSV</h3>
            <p class="mt-1 text-xs leading-relaxed text-text/60">
                Usa dos columnas: <strong>cédula, nombre</strong>. Los trabajadores se agregarán al catálogo global
                y el archivo confirmado reemplazará las asignaciones activas de este proyecto.
            </p>
            <label for="workers-csv" class="mt-4 block text-sm font-medium text-text">Archivo CSV</label>
            <input
                id="workers-csv"
                type="file"
                accept=".csv,text/csv"
                wire:model="csvFile"
                class="mt-2 block w-full cursor-pointer rounded-2xl border border-border bg-surface text-sm text-text file:mr-4 file:border-0 file:bg-background file:px-4 file:py-2.5 file:text-sm file:font-semibold file:text-primary"
            >
            @error('csvFile')
                <p class="mt-2 text-sm text-danger">{{ $message }}</p>
            @enderror

            @if (count($importRows) > 0)
                <div class="mt-4 flex flex-wrap items-center gap-2 text-xs">
                    <x-badge variant="accent">{{ $validImportCount }} válidos</x-badge>
                    @if ($invalidImportCount > 0)
                        <x-badge variant="danger">{{ $invalidImportCount }} con errores</x-badge>
                    @endif
                </div>
                <div class="mt-3 max-h-64 overflow-auto rounded-2xl border border-border bg-surface">
                    <table class="min-w-full divide-y divide-border text-left text-xs">
                        <thead class="sticky top-0 bg-background">
                            <tr>
                                <th class="px-3 py-2">Cédula</th>
                                <th class="px-3 py-2">Nombre</th>
                                <th class="px-3 py-2">Estado</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @foreach ($importRows as $row)
                                <tr wire:key="worker-import-{{ $row['line'] }}" class="{{ $row['valid'] ? '' : 'bg-danger/5' }}">
                                    <td class="px-3 py-2 font-mono">{{ $row['document_number'] ?: '—' }}</td>
                                    <td class="px-3 py-2">{{ $row['name'] ?: '—' }}</td>
                                    <td class="px-3 py-2 {{ $row['valid'] ? 'text-primary' : 'text-danger' }}">
                                        {{ $row['valid'] ? 'Listo' : $row['error'] }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <x-button
                    class="mt-4"
                    wire:click="confirmImport"
                    wire:confirm="¿Reemplazar el catálogo activo por las filas válidas del CSV? Los trabajadores omitidos quedarán inactivos."
                    :disabled="$validImportCount === 0"
                >
                    Confirmar catálogo
                </x-button>
            @endif
        </section>
    </div>

    <section class="overflow-hidden rounded-3xl border border-border bg-surface">
        <div class="border-b border-border px-5 py-4 sm:px-6">
            <h3 class="font-semibold text-text">Catálogo del proyecto</h3>
            <p class="mt-0.5 text-xs text-text/55">{{ $activeCount }} activo(s). El celular solo descarga cédula y nombre.</p>
        </div>

        @if ($workers->isEmpty())
            <div class="px-6 py-12 text-center text-sm text-text/60">
                Agrega trabajadores o importa un CSV para crear el catálogo.
            </div>
        @else
            <ul class="divide-y divide-border">
                @foreach ($workers as $worker)
                    <li wire:key="project-worker-{{ $worker->id }}" class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="font-semibold text-text">{{ $worker->name }}</p>
                                <x-badge :variant="$worker->pivot->is_active && $worker->is_active ? 'accent' : 'neutral'">
                                    {{ $worker->pivot->is_active && $worker->is_active ? 'Activo' : 'Inactivo' }}
                                </x-badge>
                            </div>
                            <p class="mt-0.5 font-mono text-xs text-text/55">{{ $worker->document_number }}</p>
                        </div>
                        <x-button
                            :variant="$worker->pivot->is_active ? 'secondary' : 'primary'"
                            size="sm"
                            wire:click="toggleWorker({{ $worker->id }})"
                            wire:confirm="{{ $worker->pivot->is_active ? '¿Desactivar esta cédula en el proyecto?' : '¿Activar nuevamente esta cédula?' }}"
                        >
                            {{ $worker->pivot->is_active ? 'Desactivar' : 'Activar' }}
                        </x-button>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
