@props([
    'variant' => 'primary',
    'size' => 'md',
    'type' => 'button',
    'href' => null,
])

@php
    $baseClasses = 'inline-flex items-center justify-center gap-2 rounded-full font-semibold transition duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:pointer-events-none disabled:opacity-50';

    $variantClasses = [
        'primary' => 'bg-primary text-white shadow-soft-sm hover:bg-primary-light',
        'secondary' => 'border border-border bg-surface text-primary shadow-soft-sm hover:bg-background',
        'accent' => 'bg-accent text-text shadow-soft-sm hover:bg-accent/80',
        'danger' => 'bg-danger text-white shadow-soft-sm hover:bg-danger/90',
        'warning' => 'bg-warning text-text shadow-soft-sm hover:bg-warning/90',
        'ghost' => 'text-primary hover:bg-primary/10',
    ];

    $sizeClasses = [
        'sm' => 'px-3.5 py-1.5 text-xs',
        'md' => 'px-5 py-2.5 text-sm',
        'lg' => 'px-6 py-3 text-base',
    ];

    $classes = $baseClasses.' '.($variantClasses[$variant] ?? $variantClasses['primary']).' '.($sizeClasses[$size] ?? $sizeClasses['md']);
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
        {{ $slot }}
    </button>
@endif
