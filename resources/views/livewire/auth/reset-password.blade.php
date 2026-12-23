<div>
    <a
        href="{{ route('login') }}"
        wire:navigate
        class="inline-flex items-center gap-2 text-sm font-semibold text-primary transition hover:text-primary-light focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
    >
        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path fill-rule="evenodd" d="M17 10a.75.75 0 0 1-.75.75H5.612l4.158 3.96a.75.75 0 1 1-1.04 1.08l-5.5-5.25a.75.75 0 0 1 0-1.08l5.5-5.25a.75.75 0 1 1 1.04 1.08L5.612 9.25H16.25A.75.75 0 0 1 17 10Z" clip-rule="evenodd" />
        </svg>
        Volver a iniciar sesión
    </a>

    <div class="mt-6">
        <p class="text-sm font-semibold uppercase tracking-[0.18em] text-primary">Recuperación de acceso</p>
        <h1 class="mt-2 text-2xl font-bold tracking-tight text-text sm:text-3xl">Restablecer contraseña</h1>
        <p class="mt-2 text-sm leading-relaxed text-text/65">
            Crea una nueva contraseña para tu cuenta. Debe tener al menos 8 caracteres.
        </p>
    </div>

    <form wire:submit="resetPassword" class="mt-6 space-y-5" novalidate>
        <x-input
            name="email"
            type="email"
            label="Correo electrónico"
            placeholder="nombre@ejemplo.com"
            wire:model="email"
            autocomplete="username"
            required
        />

        <x-input
            name="password"
            type="password"
            label="Nueva contraseña"
            hint="Mínimo 8 caracteres."
            wire:model="password"
            autocomplete="new-password"
            required
        />

        <x-input
            name="password_confirmation"
            type="password"
            label="Confirmar contraseña"
            wire:model="password_confirmation"
            autocomplete="new-password"
            required
        />

        <x-button type="submit" size="lg" class="w-full" wire:loading.attr="disabled" wire:target="resetPassword">
            <span wire:loading.remove wire:target="resetPassword">Restablecer contraseña</span>
            <span wire:loading wire:target="resetPassword">Guardando...</span>
        </x-button>
    </form>
</div>
