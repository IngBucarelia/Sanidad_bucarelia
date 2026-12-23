<div>
    <div>
        <p class="text-sm font-semibold uppercase tracking-[0.18em] text-primary">Acceso al panel</p>
        <h1 class="mt-2 text-2xl font-bold tracking-tight text-text sm:text-3xl">Iniciar sesión</h1>
        <p class="mt-2 text-sm leading-relaxed text-text/65">
            Ingresa tus credenciales para acceder al panel administrativo.
        </p>
    </div>

    @if (session('status'))
        <x-alert variant="success" class="mt-6">
            {{ session('status') }}
        </x-alert>
    @endif

    @if (session('warning'))
        <x-alert variant="warning" class="mt-6">
            {{ session('warning') }}
        </x-alert>
    @endif

    <form wire:submit="authenticate" class="mt-6 space-y-5" novalidate>
        <x-input
            name="email"
            type="email"
            label="Correo electrónico"
            placeholder="nombre@ejemplo.com"
            wire:model="email"
            autocomplete="username"
            autofocus
            required
        />

        <div>
            <div class="mb-1.5 flex items-center justify-between gap-3">
                <label for="password" class="block text-sm font-medium text-text">
                    Contraseña
                    <span class="text-danger" aria-hidden="true">*</span>
                </label>

                <a
                    href="{{ route('password.request') }}"
                    wire:navigate
                    class="text-xs font-semibold text-primary transition hover:text-primary-light focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
                >
                    ¿Olvidaste tu contraseña?
                </a>
            </div>

            <x-input
                name="password"
                id="password"
                type="password"
                wire:model="password"
                autocomplete="current-password"
                required
            />
        </div>

        <label for="remember" class="flex w-fit cursor-pointer items-center gap-2.5 text-sm text-text/75">
            <input
                id="remember"
                type="checkbox"
                wire:model="remember"
                class="h-4 w-4 rounded border-border accent-primary focus:ring-2 focus:ring-primary/30"
            >
            <span>Mantener sesión iniciada</span>
        </label>

        <x-button type="submit" size="lg" class="w-full" wire:loading.attr="disabled" wire:target="authenticate">
            <span wire:loading.remove wire:target="authenticate">Ingresar</span>
            <span wire:loading wire:target="authenticate">Ingresando...</span>
        </x-button>
    </form>

    <p class="mt-6 text-center text-xs leading-relaxed text-text/55">
        El acceso está restringido a usuarios autorizados. Si necesitas una cuenta, contacta al administrador.
    </p>
</div>
