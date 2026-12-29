@props([
    'name' => 'modal',
    'title' => null,
    'maxWidth' => 'lg',
])

@php
    $widthClasses = [
        'sm' => 'sm:max-w-sm',
        'md' => 'sm:max-w-md',
        'lg' => 'sm:max-w-lg',
        'xl' => 'sm:max-w-xl',
        '2xl' => 'sm:max-w-2xl',
        '3xl' => 'sm:max-w-3xl',
        '4xl' => 'sm:max-w-4xl',
    ];

    $widthClass = $widthClasses[$maxWidth] ?? $widthClasses['lg'];
@endphp

<div
    x-data="{ open: false }"
    x-on:open-modal.window="if ($event.detail === @js($name) || $event.detail?.[0] === @js($name) || $event.detail?.name === @js($name)) open = true"
    x-on:close-modal.window="if (! $event.detail || $event.detail === @js($name) || $event.detail?.[0] === @js($name) || $event.detail?.name === @js($name)) open = false"
    x-on:keydown.escape.window="open = false"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-center sm:p-6"
    role="dialog"
    aria-modal="true"
    @if ($title) aria-label="{{ $title }}" @endif
>
    <div
        x-show="open"
        x-transition.opacity.duration.200ms
        class="absolute inset-0 bg-sidebar/60 backdrop-blur-sm"
        x-on:click="open = false"
        aria-hidden="true"
    ></div>

    <div
        x-show="open"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="translate-y-4 opacity-0 sm:translate-y-0 sm:scale-95"
        x-transition:enter-end="translate-y-0 opacity-100 sm:scale-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="translate-y-0 opacity-100 sm:scale-100"
        x-transition:leave-end="translate-y-4 opacity-0 sm:translate-y-0 sm:scale-95"
        class="relative z-10 max-h-[90vh] w-full overflow-y-auto rounded-3xl border border-border bg-surface shadow-soft {{ $widthClass }}"
    >
        <div class="bg-linear-to-r from-primary to-primary-light px-6 py-5 text-white sm:px-8">
            <div class="flex items-start justify-between gap-4">
                <div class="min-w-0">
                    @isset($header)
                        {{ $header }}
                    @else
                        <h2 class="text-lg font-semibold">{{ $title }}</h2>
                    @endisset
                </div>

                <button
                    type="button"
                    x-on:click="open = false"
                    class="-mr-1 -mt-1 shrink-0 rounded-full p-1.5 text-white/80 transition hover:bg-white/10 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-accent"
                    aria-label="Cerrar modal"
                >
                    <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                    </svg>
                </button>
            </div>
        </div>

        <div class="p-6 sm:p-8">
            {{ $slot }}
        </div>

        @isset($footer)
            <div class="flex flex-col-reverse gap-3 border-t border-border bg-background/60 px-6 py-4 sm:flex-row sm:justify-end sm:px-8">
                {{ $footer }}
            </div>
        @endisset
    </div>
</div>
