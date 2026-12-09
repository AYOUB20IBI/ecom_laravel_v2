@props(['paginator'])

@if ($paginator->hasPages())
    <nav class="mt-12 flex items-center justify-center gap-1" aria-label="Pagination">
        @if ($paginator->onFirstPage())
            <span class="rounded-full p-2 text-black/25"><flux:icon.chevron-left class="size-5" /></span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="rounded-full p-2 hover:bg-black/5" aria-label="Page précédente"><flux:icon.chevron-left class="size-5" /></a>
        @endif
        <span class="px-3 text-sm text-black/60">Page {{ $paginator->currentPage() }} sur {{ $paginator->lastPage() }}</span>
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="rounded-full p-2 hover:bg-black/5" aria-label="Page suivante"><flux:icon.chevron-right class="size-5" /></a>
        @else
            <span class="rounded-full p-2 text-black/25"><flux:icon.chevron-right class="size-5" /></span>
        @endif
    </nav>
@endif
