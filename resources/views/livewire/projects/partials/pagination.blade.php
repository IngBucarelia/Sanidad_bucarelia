@php
    $pageName = $paginator->getPageName();
    $total = $paginator->total();
@endphp

<div class="flex flex-col gap-4 rounded-3xl border border-border bg-surface px-4 py-4 shadow-soft-sm sm:flex-row sm:items-center sm:justify-between sm:px-6">
    <p class="text-sm text-text/60">
        Mostrando
        <span class="font-semibold text-text">{{ $paginator->firstItem() }}</span>
        <span aria-hidden="true">—</span>
        <span class="font-semibold text-text">{{ $paginator->lastItem() }}</span>
        de
        <span class="font-semibold text-text">{{ $total }}</span>
        {{ $total === 1 ? 'proyecto' : 'proyectos' }}
    </p>

    @if ($paginator->hasPages())
        <nav class="flex items-center justify-between gap-2 sm:justify-end" aria-label="Paginación de proyectos">
            <button
                type="button"
                wire:click="previousPage('{{ $pageName }}')"
                wire:loading.attr="disabled"
                @disabled($paginator->onFirstPage())
                class="inline-flex items-center justify-center rounded-full border border-border bg-surface px-3.5 py-1.5 text-xs font-semibold text-text shadow-soft-sm transition hover:bg-background focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 disabled:cursor-not-allowed disabled:opacity-45"
            >
                Anterior
            </button>

            <div class="hidden items-center gap-1 sm:flex">
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <span class="inline-flex h-8 min-w-8 items-center justify-center px-2 text-xs font-semibold text-text/50" aria-hidden="true">
                            {{ $element }}
                        </span>
                    @endif

                    @if (is_array($element))
                        @foreach ($element as $page => $url)
                            @if ($page == $paginator->currentPage())
                                <span
                                    aria-current="page"
                                    class="inline-flex h-8 min-w-8 items-center justify-center rounded-full bg-primary px-2 text-xs font-bold text-white shadow-soft-sm"
                                >
                                    {{ $page }}
                                </span>
                            @else
                                <button
                                    type="button"
                                    wire:click="gotoPage({{ $page }}, '{{ $pageName }}')"
                                    wire:loading.attr="disabled"
                                    class="inline-flex h-8 min-w-8 items-center justify-center rounded-full px-2 text-xs font-semibold text-text/70 transition hover:bg-primary/10 hover:text-primary focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 disabled:cursor-wait disabled:opacity-60"
                                    aria-label="Ir a la página {{ $page }}"
                                >
                                    {{ $page }}
                                </button>
                            @endif
                        @endforeach
                    @endif
                @endforeach
            </div>

            <span class="text-xs font-medium text-text/60 sm:hidden">
                Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}
            </span>

            <button
                type="button"
                wire:click="nextPage('{{ $pageName }}')"
                wire:loading.attr="disabled"
                @disabled(! $paginator->hasMorePages())
                class="inline-flex items-center justify-center rounded-full border border-border bg-surface px-3.5 py-1.5 text-xs font-semibold text-text shadow-soft-sm transition hover:bg-background focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 disabled:cursor-not-allowed disabled:opacity-45"
            >
                Siguiente
            </button>
        </nav>
    @endif
</div>
