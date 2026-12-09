{{-- Grille / Carrousel de boucle: cards are already filled by App\Support\BuilderLoop. --}}
@if ($css !== '')<style>{!! $css !!}</style>@endif
@if ($carousel)
    <div class="ce-loop ce-loop--carousel" style="{{ $style }}" data-ce-carousel @if ($autoplay) data-ce-autoplay="{{ $autoplay }}" @endif>
        <div class="ce-loop__track" tabindex="0" aria-label="Carrousel">
            @foreach ($cards as $card)
                <div class="ce-loop__item">{!! $card !!}</div>
            @endforeach
        </div>
        @if ($arrows)
            <button type="button" class="ce-loop__arrow ce-loop__arrow--prev" data-ce-prev aria-label="Précédent">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
            </button>
            <button type="button" class="ce-loop__arrow ce-loop__arrow--next" data-ce-next aria-label="Suivant">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
            </button>
        @endif
        @if ($dots)
            <div class="ce-loop__dots" data-ce-dots></div>
        @endif
    </div>
@else
    <div class="ce-loop ce-loop--grid" style="{{ $style }}">
        @foreach ($cards as $card)
            <div class="ce-loop__item">{!! $card !!}</div>
        @endforeach
    </div>
    @if ($paginator && $paginator->hasPages())
        <nav class="ce-loop__pages" aria-label="Pagination">
            @if ($paginator->onFirstPage())
                <span class="ce-loop__page is-disabled">‹</span>
            @else
                <a class="ce-loop__page" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Page précédente">‹</a>
            @endif
            @if ($pagination === 'numbers')
                @foreach ($paginator->getUrlRange(max(1, $paginator->currentPage() - 2), min($paginator->lastPage(), $paginator->currentPage() + 2)) as $number => $url)
                    @if ($number === $paginator->currentPage())
                        <span class="ce-loop__page is-current" aria-current="page">{{ $number }}</span>
                    @else
                        <a class="ce-loop__page" href="{{ $url }}">{{ $number }}</a>
                    @endif
                @endforeach
            @else
                <span class="ce-loop__status">Page {{ $paginator->currentPage() }} sur {{ $paginator->lastPage() }}</span>
            @endif
            @if ($paginator->hasMorePages())
                <a class="ce-loop__page" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Page suivante">›</a>
            @else
                <span class="ce-loop__page is-disabled">›</span>
            @endif
        </nav>
    @endif
@endif
