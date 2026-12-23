@props([
    'title' => null,
    'subtitle' => null,
    'highlight' => false,
    'padding' => 'p-6 sm:p-8',
])

<div {{ $attributes->merge(['class' => 'overflow-hidden rounded-3xl border border-border bg-surface shadow-soft']) }}>
    @if ($title || isset($header))
        @if ($highlight)
            <div class="bg-linear-to-r from-primary to-primary-light px-6 py-5 text-white sm:px-8">
                @isset($header)
                    {{ $header }}
                @else
                    <h3 class="text-lg font-semibold">{{ $title }}</h3>
                    @if ($subtitle)
                        <p class="mt-1 text-sm text-accent">{{ $subtitle }}</p>
                    @endif
                @endisset
            </div>
        @else
            <div class="border-b border-border px-6 py-5 sm:px-8">
                @isset($header)
                    {{ $header }}
                @else
                    <h3 class="text-lg font-semibold text-text">{{ $title }}</h3>
                    @if ($subtitle)
                        <p class="mt-1 text-sm text-text/60">{{ $subtitle }}</p>
                    @endif
                @endisset
            </div>
        @endif
    @endif

    <div class="{{ $padding }}">
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="border-t border-border bg-background/60 px-6 py-4 sm:px-8">
            {{ $footer }}
        </div>
    @endisset
</div>
