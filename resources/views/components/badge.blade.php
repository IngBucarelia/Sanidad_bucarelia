@props([
    'variant' => 'primary',
])

@php
    $variantClasses = [
        'primary' => 'bg-primary text-white',
        'accent' => 'bg-accent text-text',
        'neutral' => 'border border-border bg-background text-text/70',
        'warning' => 'bg-warning/20 text-text',
        'danger' => 'bg-danger/10 text-danger',
    ];

    $classes = 'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold '.($variantClasses[$variant] ?? $variantClasses['primary']);
@endphp

<span {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</span>
