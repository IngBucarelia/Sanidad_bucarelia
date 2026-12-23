@php
    $isDraft = $createdAsDraft || $createdProject->status === \App\Models\Project::STATUS_DRAFT;
@endphp

<div class="mx-auto max-w-2xl">
    <x-card padding="p-6 text-center sm:p-10">
        <span class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-primary/10 text-primary" aria-hidden="true">
            <svg class="h-8 w-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="m5 13 4 4L19 7" />
            </svg>
        </span>

        <x-badge :variant="$isDraft ? 'warning' : 'accent'" class="mt-5">
            {{ $isDraft ? 'Borrador guardado' : 'Proyecto creado' }}
        </x-badge>

        <h2 class="mt-4 text-2xl font-bold tracking-tight text-text sm:text-3xl">
            {{ $isDraft ? 'Tu borrador está listo' : '¡Tu proyecto está listo!' }}
        </h2>

        <p class="mx-auto mt-3 max-w-lg text-sm leading-relaxed text-text/65 sm:text-base">
            @if ($isDraft)
                Guardamos «{{ $createdProject->name }}» como borrador. Puedes entrar cuando quieras para completarlo.
            @else
                Creamos «{{ $createdProject->name }}» correctamente. Ya puedes empezar a organizar tu trabajo.
            @endif
        </p>

        <div class="mt-7 flex flex-col justify-center gap-3 sm:flex-row">
            <x-button
                href="{{ route('projects.show', $createdProject) }}"
                wire:navigate
                size="lg"
                class="min-h-12 w-full sm:w-auto"
            >
                Ver proyecto
            </x-button>
            <x-button
                href="{{ route('projects.index') }}"
                wire:navigate
                variant="secondary"
                size="lg"
                class="min-h-12 w-full sm:w-auto"
            >
                Ir a proyectos
            </x-button>
        </div>
    </x-card>
</div>
