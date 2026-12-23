<div>
    <h2 class="text-2xl font-bold tracking-tight text-text sm:text-3xl">¿Qué vas a registrar?</h2>
    <p class="mt-2 text-sm leading-relaxed text-text/65 sm:text-base">
        Escribe un nombre y, si quieres, una descripción breve. Podrás cambiarlos después.
    </p>

    <div class="mt-6 space-y-6">
        <x-input
            name="name"
            label="Nombre del proyecto"
            placeholder="Ej. Censo de aves en la reserva El Roble"
            hint="Usa un nombre corto y fácil de reconocer. Ejemplo: «Monitoreo de plagas en cultivos de la vereda»."
            wire:model="name"
            autocomplete="off"
            maxlength="255"
            required
        />

        <x-textarea
            name="description"
            label="Descripción (opcional)"
            placeholder="Ej. Registraremos qué animales vemos, cuántos y en qué lugar."
            hint="Cuenta en pocas palabras qué quieres lograr. Ejemplo: «Registrar avistamientos de fauna y los lugares donde aparecen»."
            wire:model="description"
            rows="5"
            maxlength="2000"
        />
    </div>

    <div class="mt-5 rounded-2xl border border-border bg-background/50 p-4">
        <p class="text-xs font-semibold uppercase tracking-wide text-text/50">Ejemplos</p>
        <ul class="mt-2 space-y-1.5 text-sm leading-relaxed text-text/70">
            <li>«Monitoreo de plagas en cultivos de la vereda»</li>
            <li>«Censo de aves en la reserva El Roble»</li>
            <li>«Novedades de seguridad del corregimiento»</li>
        </ul>
    </div>
</div>
