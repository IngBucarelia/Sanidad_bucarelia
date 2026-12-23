@props([
    'variant' => 'info',
    'title' => null,
    'dismissible' => false,
])

@php
    $styles = [
        'success' => [
            'wrapper' => 'border-primary/20 bg-primary/5',
            'icon' => 'text-primary',
            'title' => 'text-primary',
        ],
        'info' => [
            'wrapper' => 'border-primary-light/25 bg-surface',
            'icon' => 'text-primary-light',
            'title' => 'text-primary',
        ],
        'warning' => [
            'wrapper' => 'border-warning/40 bg-warning/10',
            'icon' => 'text-warning',
            'title' => 'text-text',
        ],
        'danger' => [
            'wrapper' => 'border-danger/25 bg-danger/5',
            'icon' => 'text-danger',
            'title' => 'text-danger',
        ],
    ];

    $style = $styles[$variant] ?? $styles['info'];
    $classes = 'flex items-start gap-3 rounded-2xl border p-4 shadow-soft-sm '.$style['wrapper'];
    $role = in_array($variant, ['warning', 'danger'], true) ? 'alert' : 'status';
@endphp

<div
    @if ($dismissible)
        x-data="{ show: true }"
        x-show="show"
        x-transition
    @endif
    role="{{ $role }}"
    {{ $attributes->merge(['class' => $classes]) }}
>
    <span class="mt-0.5 shrink-0 {{ $style['icon'] }}" aria-hidden="true">
        @switch($variant)
            @case('success')
                <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" />
                </svg>
                @break

            @case('warning')
                <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495ZM10 5a.75.75 0 0 1 .75.75v3.5a.75.75 0 0 1-1.5 0v-3.5A.75.75 0 0 1 10 5Zm0 9a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd" />
                </svg>
                @break

            @case('danger')
                <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-8-5a.75.75 0 0 1 .75.75v4.5a.75.75 0 0 1-1.5 0v-4.5A.75.75 0 0 1 10 5Zm0 10a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd" />
                </svg>
                @break

            @default
                <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-7-4a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM9 9a.75.75 0 0 0 0 1.5h.253a.25.25 0 0 1 .244.304l-.459 2.066A1.75 1.75 0 0 0 10.747 15H11a.75.75 0 0 0 0-1.5h-.253a.25.25 0 0 1-.244-.304l.459-2.066A1.75 1.75 0 0 0 9.253 9H9Z" clip-rule="evenodd" />
                </svg>
        @endswitch
    </span>

    <div class="min-w-0 flex-1">
        @if ($title)
            <p class="text-sm font-semibold {{ $style['title'] }}">{{ $title }}</p>
        @endif

        @if ($slot->isNotEmpty())
            <div class="text-sm text-text/80 {{ $title ? 'mt-1' : '' }}">
                {{ $slot }}
            </div>
        @endif
    </div>

    @if ($dismissible)
        <button
            type="button"
            x-on:click="show = false"
            class="-mr-1 -mt-1 shrink-0 rounded-full p-1 text-text/50 transition hover:bg-text/5 hover:text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
            aria-label="Cerrar alerta"
        >
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
            </svg>
        </button>
    @endif
</div>
