@props([
    'code' => '404',
    'title' => 'Algo salió mal',
    'description' => 'No pudimos completar tu solicitud.',
])

@php
    $appName = config('app.name', 'Sanidad Bucarelia');
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }} ({{ $code }}) · {{ $appName }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-background font-sans text-text antialiased">
    <main class="relative flex min-h-screen items-center justify-center overflow-hidden px-4 py-10 sm:px-6 lg:px-8">
        <div class="pointer-events-none absolute -left-24 top-1/4 h-72 w-72 rounded-full bg-accent/20 blur-3xl" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -right-24 bottom-1/4 h-80 w-80 rounded-full bg-primary-light/15 blur-3xl" aria-hidden="true"></div>

        <div class="relative w-full max-w-lg">
            <div class="mb-8 flex justify-center">
                <a href="{{ url('/') }}" class="rounded-2xl focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30">
                    <x-brand class="text-primary" />
                </a>
            </div>

            <x-card padding="p-8 text-center sm:p-10">
                <p class="text-7xl font-black tracking-tight text-primary sm:text-8xl">{{ $code }}</p>
                <span class="mx-auto mt-4 block h-1.5 w-16 rounded-full bg-accent" aria-hidden="true"></span>
                <h1 class="mt-5 text-2xl font-bold tracking-tight text-text sm:text-3xl">{{ $title }}</h1>
                <p class="mt-3 text-sm leading-relaxed text-text/70 sm:text-base">{{ $description }}</p>

                <div class="mt-8">
                    <x-button href="{{ url('/') }}" size="lg">Volver al inicio</x-button>
                </div>
            </x-card>
        </div>
    </main>
</body>
</html>
