@php
    $pageTitle = $title ?? 'Acceso';
    $appName = config('app.name', 'Sanidad Bucarelia');
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $pageTitle }} · {{ $appName }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-background font-sans text-text antialiased">
    <div class="relative flex min-h-screen items-center justify-center overflow-hidden px-4 py-8 sm:px-6 lg:px-8">
        <div class="pointer-events-none absolute -left-24 top-1/4 h-72 w-72 rounded-full bg-accent/20 blur-3xl" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -right-24 bottom-1/4 h-80 w-80 rounded-full bg-primary-light/15 blur-3xl" aria-hidden="true"></div>

        <div class="relative w-full max-w-5xl">
            <div class="grid overflow-hidden rounded-3xl border border-border bg-surface shadow-soft lg:grid-cols-[1.05fr_1fr]">
                <aside class="relative hidden flex-col justify-between overflow-hidden bg-linear-to-br from-sidebar via-primary to-primary-light p-10 text-white lg:flex">
                    <div class="pointer-events-none absolute -right-16 -top-16 h-52 w-52 rounded-full bg-accent/15 blur-2xl" aria-hidden="true"></div>

                    <div class="relative">
                        <x-brand class="text-white" />

                        <p class="mt-14 text-xs font-semibold uppercase tracking-[0.2em] text-accent">
                            Gestión de información de campo
                        </p>
                        <h2 class="mt-4 text-3xl font-bold leading-tight tracking-tight">
                            Datos claros para tomar mejores decisiones.
                        </h2>
                        <p class="mt-4 max-w-md text-sm leading-relaxed text-white/75">
                            Una plataforma centralizada para registrar, organizar y consultar la información de campo de tu equipo.
                        </p>
                    </div>

                    <ul class="relative mt-12 space-y-4 text-sm text-white/80">
                        <li class="flex items-start gap-3">
                            <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-accent/15 text-accent" aria-hidden="true">
                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M16.704 5.29a.75.75 0 0 1 .006 1.06l-7.5 7.5a.75.75 0 0 1-1.06 0l-3.5-3.5a.75.75 0 1 1 1.06-1.06l2.97 2.97 6.97-6.97a.75.75 0 0 1 1.06 0Z" clip-rule="evenodd" />
                                </svg>
                            </span>
                            <span>Información organizada y trazable.</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-accent/15 text-accent" aria-hidden="true">
                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M16.704 5.29a.75.75 0 0 1 .006 1.06l-7.5 7.5a.75.75 0 0 1-1.06 0l-3.5-3.5a.75.75 0 1 1 1.06-1.06l2.97 2.97 6.97-6.97a.75.75 0 0 1 1.06 0Z" clip-rule="evenodd" />
                                </svg>
                            </span>
                            <span>Acceso seguro para cada integrante del equipo.</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-accent/15 text-accent" aria-hidden="true">
                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M16.704 5.29a.75.75 0 0 1 .006 1.06l-7.5 7.5a.75.75 0 0 1-1.06 0l-3.5-3.5a.75.75 0 1 1 1.06-1.06l2.97 2.97 6.97-6.97a.75.75 0 0 1 1.06 0Z" clip-rule="evenodd" />
                                </svg>
                            </span>
                            <span>Un solo lugar para consultar la operación diaria.</span>
                        </li>
                    </ul>
                </aside>

                <main class="flex items-center justify-center p-6 sm:p-10 lg:p-12">
                    <div class="w-full max-w-md">
                        <div class="mb-8 flex justify-center lg:hidden">
                            <x-brand class="text-primary" />
                        </div>

                        {{ $slot }}
                    </div>
                </main>
            </div>

            <p class="mt-6 text-center text-xs text-text/50">
                © {{ date('Y') }} {{ $appName }}. Todos los derechos reservados.
            </p>
        </div>
    </div>

    @livewireScripts
</body>
</html>
