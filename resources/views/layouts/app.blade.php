@php
    $pageTitle = $title ?? 'Panel';
    $appName = config('app.name', 'Sanidad Bucarelia');
    $authUser = auth()->user();
    $userName = $authUser?->name ?? 'Usuario';
    $userEmail = $authUser?->email ?? '';
    $userInitial = mb_strtoupper(mb_substr(trim($userName), 0, 1));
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
    <a
        href="#contenido-principal"
        class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[60] focus:rounded-full focus:bg-primary focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white focus:outline-none focus:ring-2 focus:ring-accent"
    >
        Saltar al contenido
    </a>

    <div
        class="min-h-screen lg:flex"
        x-data="{
            sidebarCollapsed: (() => {
                try {
                    return window.localStorage.getItem('panel-sidebar-collapsed') === '1';
                } catch (error) {
                    return false;
                }
            })(),
            mobileSidebarOpen: false,
            toggleSidebar() {
                this.sidebarCollapsed = ! this.sidebarCollapsed;
                try {
                    window.localStorage.setItem('panel-sidebar-collapsed', this.sidebarCollapsed ? '1' : '0');
                } catch (error) {}
            }
        }"
        x-on:keydown.escape.window="mobileSidebarOpen = false"
    >
        {{-- Mobile overlay --}}
        <div
            x-show="mobileSidebarOpen"
            x-cloak
            x-transition.opacity.duration.200ms
            class="fixed inset-0 z-40 bg-sidebar/60 backdrop-blur-sm lg:hidden"
            x-on:click="mobileSidebarOpen = false"
            aria-hidden="true"
        ></div>

        {{-- Mobile sidebar --}}
        <aside
            id="mobile-sidebar"
            x-show="mobileSidebarOpen"
            x-cloak
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="-translate-x-full"
            x-transition:enter-end="translate-x-0"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="translate-x-0"
            x-transition:leave-end="-translate-x-full"
            class="fixed inset-y-0 left-0 z-50 flex w-72 max-w-[85vw] flex-col bg-sidebar text-white shadow-soft lg:hidden"
            role="dialog"
            aria-modal="true"
            aria-label="Menú de navegación"
        >
            <div class="flex h-16 items-center justify-between gap-3 border-b border-white/10 px-5">
                <a href="{{ route('dashboard') }}" wire:navigate class="flex min-w-0 items-center gap-3 rounded-2xl focus:outline-none focus-visible:ring-2 focus-visible:ring-accent">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-accent text-sidebar shadow-soft-sm" aria-hidden="true">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z" />
                        </svg>
                    </span>
                    <span class="min-w-0 text-left">
                        <span class="block truncate text-xs font-bold uppercase tracking-[0.14em] text-white">{{ $appName }}</span>
                        <span class="block truncate text-[11px] text-white/55">Gestión de campo</span>
                    </span>
                </a>

                <button
                    type="button"
                    x-on:click="mobileSidebarOpen = false"
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-white/70 transition hover:bg-white/10 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-accent"
                    aria-label="Cerrar menú de navegación"
                >
                    <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                    </svg>
                </button>
            </div>

            <nav class="flex-1 overflow-y-auto px-3 py-4" aria-label="Secciones del panel">
                @include('layouts.partials.sidebar-nav', ['collapsible' => false])
            </nav>

            <div class="border-t border-white/10 p-4">
                <div class="rounded-2xl bg-white/5 p-3">
                    <p class="truncate text-sm font-semibold text-white">{{ $userName }}</p>
                    <p class="mt-0.5 truncate text-xs text-white/55">{{ $userEmail }}</p>
                </div>
            </div>
        </aside>

        {{-- Desktop sidebar --}}
        <aside
            id="desktop-sidebar"
            class="sticky top-0 hidden h-screen shrink-0 flex-col bg-sidebar text-white shadow-soft transition-[width] duration-200 ease-out lg:flex"
            :class="sidebarCollapsed ? 'w-20' : 'w-72'"
            aria-label="Navegación principal"
        >
            <div class="border-b border-white/10 p-4" :class="sidebarCollapsed ? 'px-3' : ''">
                <div class="flex items-center justify-between gap-2" x-show="!sidebarCollapsed" x-cloak>
                    <a href="{{ route('dashboard') }}" wire:navigate class="flex min-w-0 items-center gap-3 rounded-2xl focus:outline-none focus-visible:ring-2 focus-visible:ring-accent">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-accent text-sidebar shadow-soft-sm" aria-hidden="true">
                            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z" />
                            </svg>
                        </span>
                        <span class="min-w-0 text-left">
                            <span class="block truncate text-xs font-bold uppercase tracking-[0.14em] text-white">{{ $appName }}</span>
                            <span class="block truncate text-[11px] text-white/55">Gestión de campo</span>
                        </span>
                    </a>

                    <button
                        type="button"
                        x-on:click="toggleSidebar()"
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-white/65 transition hover:bg-white/10 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-accent"
                        aria-label="Contraer menú lateral"
                        aria-controls="desktop-sidebar"
                        :aria-expanded="(! sidebarCollapsed).toString()"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M12.79 5.23a.75.75 0 0 1-.02 1.06L8.832 10l3.938 3.71a.75.75 0 1 1-1.04 1.08l-4.5-4.25a.75.75 0 0 1 0-1.08l4.5-4.25a.75.75 0 0 1 1.06.02Z" clip-rule="evenodd" />
                        </svg>
                    </button>
                </div>

                <div class="flex flex-col items-center gap-2" x-show="sidebarCollapsed" x-cloak>
                    <a href="{{ route('dashboard') }}" wire:navigate class="flex h-10 w-10 items-center justify-center rounded-2xl bg-accent text-sidebar shadow-soft-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-accent" aria-label="{{ $appName }} — Ir al panel">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z" />
                        </svg>
                    </a>

                    <button
                        type="button"
                        x-on:click="toggleSidebar()"
                        class="flex h-9 w-9 items-center justify-center rounded-full text-white/65 transition hover:bg-white/10 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-accent"
                        aria-label="Expandir menú lateral"
                        aria-controls="desktop-sidebar"
                        :aria-expanded="(! sidebarCollapsed).toString()"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.168 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z" clip-rule="evenodd" />
                        </svg>
                    </button>
                </div>
            </div>

            <nav class="flex-1 overflow-y-auto px-3 py-4" aria-label="Secciones del panel">
                @include('layouts.partials.sidebar-nav', ['collapsible' => true])
            </nav>

            <div class="border-t border-white/10 p-4" x-show="!sidebarCollapsed" x-cloak>
                <div class="rounded-2xl bg-white/5 p-3">
                    <p class="truncate text-sm font-semibold text-white">{{ $userName }}</p>
                    <p class="mt-0.5 truncate text-xs text-white/55">{{ $userEmail }}</p>
                </div>
            </div>

            <div class="border-t border-white/10 p-4" x-show="sidebarCollapsed" x-cloak>
                <div class="mx-auto flex h-10 w-10 items-center justify-center rounded-full bg-white/10 text-sm font-bold text-accent" title="{{ $userName }}">
                    {{ $userInitial }}
                </div>
            </div>
        </aside>

        <div class="flex min-h-screen min-w-0 flex-1 flex-col">
            {{-- Top bar --}}
            <header class="sticky top-0 z-30 border-b border-border bg-surface/90 backdrop-blur">
                <div class="flex h-16 items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                    <div class="flex min-w-0 items-center gap-3">
                        <button
                            type="button"
                            x-on:click="mobileSidebarOpen = true"
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-border bg-surface text-primary transition hover:bg-background focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 lg:hidden"
                            aria-label="Abrir menú de navegación"
                            aria-controls="mobile-sidebar"
                            :aria-expanded="mobileSidebarOpen.toString()"
                        >
                            <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd" d="M2 4.75A.75.75 0 0 1 2.75 4h14.5a.75.75 0 0 1 0 1.5H2.75A.75.75 0 0 1 2 4.75Zm0 10.5a.75.75 0 0 1 .75-.75h14.5a.75.75 0 0 1 0 1.5H2.75a.75.75 0 0 1-.75-.75ZM2 10a.75.75 0 0 1 .75-.75h14.5a.75.75 0 0 1 0 1.5H2.75A.75.75 0 0 1 2 10Z" clip-rule="evenodd" />
                            </svg>
                        </button>

                        <h1 class="truncate text-lg font-bold tracking-tight text-text sm:text-xl">{{ $pageTitle }}</h1>
                    </div>

                    {{-- User menu --}}
                    <div class="relative" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.window="open = false">
                        <button
                            type="button"
                            x-on:click="open = ! open"
                            class="flex items-center gap-3 rounded-full border border-border bg-surface py-1.5 pl-2 pr-3 shadow-soft-sm transition hover:bg-background focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
                            aria-haspopup="menu"
                            :aria-expanded="open.toString()"
                        >
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-bold text-white" aria-hidden="true">
                                {{ $userInitial }}
                            </span>
                            <span class="hidden min-w-0 text-left sm:block">
                                <span class="block max-w-40 truncate text-sm font-semibold text-text">{{ $userName }}</span>
                                <span class="block max-w-40 truncate text-xs text-text/55">{{ $userEmail }}</span>
                            </span>
                            <svg class="h-4 w-4 shrink-0 text-text/50" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                            </svg>
                        </button>

                        <div
                            x-show="open"
                            x-cloak
                            x-transition:enter="transition ease-out duration-150"
                            x-transition:enter-start="scale-95 opacity-0"
                            x-transition:enter-end="scale-100 opacity-100"
                            x-transition:leave="transition ease-in duration-100"
                            x-transition:leave-start="scale-100 opacity-100"
                            x-transition:leave-end="scale-95 opacity-0"
                            class="absolute right-0 mt-2 w-64 origin-top-right rounded-2xl border border-border bg-surface p-2 shadow-soft"
                            role="menu"
                        >
                            <div class="border-b border-border px-3 py-2.5">
                                <p class="truncate text-sm font-semibold text-text">{{ $userName }}</p>
                                <p class="mt-0.5 truncate text-xs text-text/55">{{ $userEmail }}</p>
                            </div>

                            <div class="pt-1.5">
                                <livewire:auth.logout />
                            </div>
                        </div>
                    </div>
                </div>
            </header>

            <main id="contenido-principal" class="flex-1 px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
                {{ $slot }}
            </main>
        </div>
    </div>

    @livewireScripts
</body>
</html>
