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
        <h1 class="mt-2 text-2xl font-bold tracking-tight text-text sm:text-3xl">Recuperar contraseña</h1>
        <p class="mt-2 text-sm leading-relaxed text-text/65">
            Ingresa el correo electrónico de tu cuenta y te enviaremos un enlace para restablecer tu contraseña.
        </p>
    </div>

    @if ($statusMessage !== '')
        <x-alert variant="success" class="mt-6">
            {{ $statusMessage }}
        </x-alert>
    @endif

    <form wire:submit="sendResetLink" class="mt-6 space-y-5" novalidate>
        <x-input
            name="email"
            type="email"
            label="Correo electrónico"
            placeholder="nombre@ejemplo.com"
            wire:model="email"
            autocomplete="email"
            autofocus
            required
        />

        <x-button type="submit" size="lg" class="w-full" wire:loading.attr="disabled" wire:target="sendResetLink">
            <span wire:loading.remove wire:target="sendResetLink">Enviar enlace</span>
            <span wire:loading wire:target="sendResetLink">Enviando...</span>
        </x-button>
    </form>

    <p class="mt-5 text-center text-xs leading-relaxed text-text/55">
        Si no recibes el correo en unos minutos, revisa tu carpeta de correo no deseado.
    </p>
</div>
