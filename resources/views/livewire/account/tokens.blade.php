<div class="space-y-5">
    @if (session('success'))
        <x-alert variant="success" title="Operación exitosa">{{ session('success') }}</x-alert>
    @endif
    <x-card>
        <h2 class="text-xl font-bold text-text">Tokens de API</h2>
        <p class="mt-2 text-sm text-text/65">Revoca los accesos de dispositivos que ya no uses. Los tokens se crean al iniciar sesión en la API.</p>
        @forelse ($tokens as $token)
            <div class="flex flex-col gap-3 border-b border-border py-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="font-semibold">{{ $token->name }}</p>
                    <p class="text-sm text-text/60">Creado: {{ $token->created_at->format('d/m/Y H:i') }} · Último uso: {{ $token->last_used_at?->format('d/m/Y H:i') ?? 'Nunca' }}</p>
                </div>
                <x-button variant="danger" size="sm" wire:click="revoke({{ $token->id }})" wire:confirm="¿Revocar este token? El dispositivo perderá el acceso.">Revocar</x-button>
            </div>
        @empty
            <p class="mt-4 text-sm text-text/60">No tienes tokens activos.</p>
        @endforelse
    </x-card>
</div>
