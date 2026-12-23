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
        {{ $total === 1 ? 'lista' : 'listas' }}
    </p>

    @if ($paginator->hasPages())
        <nav class="flex items-center justify-between gap-2 sm:justify-end" aria-label="Paginación de catálogos">
            <button
                type="button"
                wire:click="previousPage('{{ $pageName }}')"
                wire:loading.attr="disabled"
                @disabled($paginator->onFirstPage())
                class="inline-flex items-center gap-1.5 rounded-full border border-border bg-surface px-3.5 py-2 text-xs font-semibold text-text transition hover:bg-background focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 disabled:cursor-not-allowed disabled:opacity-40"
            >
                Anterior
            </button>

            <span class="text-xs font-medium text-text/60">
                Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}
            </span>

            <button
                type="button"
                wire:click="nextPage('{{ $pageName }}')"
                wire:loading.attr="disabled"
                @disabled(! $paginator->hasMorePages())
                class="inline-flex items-center gap-1.5 rounded-full border border-border bg-surface px-3.5 py-2 text-xs font-semibold text-text transition hover:bg-background focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 disabled:cursor-not-allowed disabled:opacity-40"
            >
                Siguiente
            </button>
        </nav>
    @endif
</div>
