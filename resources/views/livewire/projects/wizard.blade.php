@php
    $stepLabels = [
        1 => 'Empezar',
        2 => 'Qué registrar',
        3 => 'Identificar',
        4 => 'Equipo',
    ];
    $progress = (int) round(($step / 4) * 100);
@endphp

<div class="mx-auto max-w-4xl space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a
            href="{{ route('projects.index') }}"
            wire:navigate
            class="inline-flex items-center gap-2 rounded-full text-sm font-semibold text-primary transition hover:text-primary-light focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
        >
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M17 10a.75.75 0 0 1-.75.75H5.612l4.158 3.96a.75.75 0 1 1-1.04 1.08l-5.5-5.25a.75.75 0 0 1 0-1.08l5.5-5.25a.75.75 0 1 1 1.04 1.08L5.612 9.25H16.25A.75.75 0 0 1 17 10Z" clip-rule="evenodd" />
            </svg>
            Volver a proyectos
        </a>

        <p class="text-sm font-semibold text-text/60" aria-live="polite">Paso {{ $step }} de 4</p>
    </div>

    <div>
        <div class="flex items-center justify-between gap-4">
            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-primary">Nuevo proyecto</p>
            <span class="text-xs font-medium text-text/55">{{ $stepLabels[$step] }}</span>
        </div>

        <div
            class="mt-3 h-2.5 w-full overflow-hidden rounded-full bg-border"
            role="progressbar"
            aria-label="Progreso de creación del proyecto"
            aria-valuemin="1"
            aria-valuemax="4"
            aria-valuenow="{{ $step }}"
            aria-valuetext="Paso {{ $step }} de 4"
        >
            <div class="h-full rounded-full bg-primary transition-all duration-300" style="width: {{ $progress }}%"></div>
        </div>

        <ol class="mt-3 hidden grid-cols-4 gap-2 sm:grid" aria-label="Pasos del asistente">
            @foreach ($stepLabels as $number => $label)
                <li
                    class="flex items-center gap-2 text-xs font-medium {{ $number === $step ? 'text-primary' : ($number < $step ? 'text-text/70' : 'text-text/40') }}"
                    @if ($number === $step) aria-current="step" @endif
                >
                    <span
                        class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full {{ $number === $step ? 'bg-primary text-white' : ($number < $step ? 'bg-primary/15 text-primary' : 'bg-background text-text/45 ring-1 ring-border') }}"
                        aria-hidden="true"
                    >
                        @if ($number < $step)
                            <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M16.704 5.29a.75.75 0 0 1 .006 1.06l-7.5 7.5a.75.75 0 0 1-1.06 0l-3.5-3.5a.75.75 0 1 1 1.06-1.06l2.97 2.97 6.97-6.97a.75.75 0 0 1 1.054 0Z" clip-rule="evenodd" />
                            </svg>
                        @else
                            {{ $number }}
                        @endif
                    </span>
                    <span>{{ $label }}</span>
                </li>
            @endforeach
        </ol>
    </div>

    <x-card padding="p-5 sm:p-8">
        @if ($step === 1)
            @include('livewire.projects.partials.wizard-step-1')
        @elseif ($step === 2)
            @include('livewire.projects.partials.wizard-step-2')
        @elseif ($step === 3)
            @include('livewire.projects.partials.wizard-step-3')
        @else
            @include('livewire.projects.partials.wizard-step-4')
        @endif
    </x-card>

    <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            @if ($step > 1)
                <x-button
                    variant="secondary"
                    size="lg"
                    wire:click="previousStep"
                    wire:loading.attr="disabled"
                    wire:target="previousStep"
                    class="min-h-12 w-full sm:w-auto"
                >
                    Atrás
                </x-button>
            @else
                <x-button variant="secondary" size="lg" disabled class="min-h-12 w-full sm:w-auto">
                    Atrás
                </x-button>
            @endif
        </div>

        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center">
            <x-button
                variant="secondary"
                size="lg"
                wire:click="saveDraft"
                wire:loading.attr="disabled"
                wire:target="saveDraft"
                class="min-h-12 w-full sm:w-auto"
            >
                <span wire:loading.remove wire:target="saveDraft">Guardar como borrador</span>
                <span wire:loading wire:target="saveDraft">Guardando...</span>
            </x-button>

            @if ($step < 4)
                <x-button
                    size="lg"
                    wire:click="nextStep"
                    wire:loading.attr="disabled"
                    wire:target="nextStep"
                    class="min-h-12 w-full sm:w-auto"
                >
                    <span wire:loading.remove wire:target="nextStep">Siguiente</span>
                    <span wire:loading wire:target="nextStep">Revisando...</span>
                </x-button>
            @else
                <x-button
                    size="lg"
                    wire:click="createProject"
                    wire:loading.attr="disabled"
                    wire:target="createProject"
                    class="min-h-12 w-full sm:w-auto"
                >
                    <span wire:loading.remove wire:target="createProject">Crear proyecto</span>
                    <span wire:loading wire:target="createProject">Creando...</span>
                </x-button>
            @endif
        </div>
    </div>
</div>
