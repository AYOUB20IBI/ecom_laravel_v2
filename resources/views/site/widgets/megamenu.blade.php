{{--
    Méga menu (b7al Shopify / PrestaShop): menu from Contenu › Menus, 3 levels.
    layout "bar": desktop navigation, full-width panels (columns or big picture + links).
    layout "drawer": burger button + off-canvas menu for mobile / tablet.
--}}
@php
    $columnsOf = function (array $link) {
        // Sub-items with their own links are columns; single links are grouped in one column.
        $columns = [];
        $loose = [];
        foreach ($link['children'] as $child) {
            if (! empty($child['children'])) {
                if ($loose) { $columns[] = ['label' => null, 'url' => null, 'children' => $loose]; $loose = []; }
                $columns[] = $child;
            } else {
                $loose[] = $child;
            }
        }
        if ($loose) { $columns[] = ['label' => null, 'url' => null, 'children' => $loose]; }

        return $columns;
    };
@endphp

@if ($drawer)
    <div class="ce-mm-drawer lg:hidden" x-data="{ open: false, sub: null }" @keydown.escape.window="open = false">
        <button type="button" class="ce-mm-drawer__burger" @click="open = true" aria-label="Ouvrir le menu" :aria-expanded="open">
            <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
        </button>
        <template x-teleport="body">
            <div x-show="open" x-cloak class="ce-mm-drawer__wrap" role="dialog" aria-modal="true" aria-label="Menu">
                <div class="ce-mm-drawer__backdrop" @click="open = false" x-show="open" x-transition.opacity></div>
                <nav class="ce-mm-drawer__panel" x-show="open" x-transition:enter="transition duration-200" x-transition:enter-start="-translate-x-full" x-transition:leave="transition duration-150" x-transition:leave-end="-translate-x-full" aria-label="Menu mobile">
                    <div class="ce-mm-drawer__head">
                        <span class="ce-mm-drawer__title">Menu</span>
                        <button type="button" class="ce-mm-drawer__close" @click="open = false" aria-label="Fermer le menu">
                            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                        </button>
                    </div>
                    <ul class="ce-mm-drawer__list">
                        @foreach ($links as $i => $link)
                            <li>
                                @if (empty($link['children']))
                                    <a href="{{ $link['url'] }}" class="ce-mm-drawer__top">{{ $link['label'] }}</a>
                                @else
                                    <button type="button" class="ce-mm-drawer__top" @click="sub = sub === {{ $i }} ? null : {{ $i }}" :aria-expanded="sub === {{ $i }}">
                                        {{ $link['label'] }}
                                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" :class="sub === {{ $i }} && 'rotate-180'" class="transition" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                                    </button>
                                    <div x-show="sub === {{ $i }}" x-cloak class="ce-mm-drawer__sub">
                                        <a href="{{ $link['url'] }}" class="ce-mm-drawer__all">Tout voir · {{ $link['label'] }}</a>
                                        @foreach ($columnsOf($link) as $column)
                                            @if ($column['label'])
                                                <a href="{{ $column['url'] }}" class="ce-mm-drawer__heading">{{ $column['label'] }}</a>
                                            @endif
                                            @foreach ($column['children'] as $child)
                                                <a href="{{ $child['url'] }}" class="ce-mm-drawer__link">{{ $child['label'] }}</a>
                                            @endforeach
                                        @endforeach
                                        @if (! empty($link['mega']['images'] ?? null))
                                            <div class="ce-mm-drawer__images">
                                                @foreach ($link['mega']['images'] as $image)
                                                    <a href="{{ $image['url'] ?? $link['url'] }}" class="ce-mm-card">
                                                        <img src="{{ $image['src'] }}" alt="" loading="lazy">
                                                        @if ($image['title'])<span>{{ $image['title'] }}</span>@endif
                                                    </a>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </nav>
            </div>
        </template>
    </div>
@else
    <nav class="ce-mm hidden lg:block" aria-label="Menu principal" x-data="ceMegaMenu" @keydown.escape="close()" @click.outside="close()">
        <ul class="ce-mm__bar">
            @foreach ($links as $i => $link)
                @php $hasPanel = ! empty($link['children']); $link['mega'] ??= null; @endphp
                <li class="ce-mm__item" @if ($hasPanel) @mouseenter="hover({{ $i }})" @mouseleave="leave()" @endif>
                    <a href="{{ $link['url'] }}" class="ce-mm__top" :class="open === {{ $i }} && 'is-open'"
                       @if ($hasPanel) aria-haspopup="true" :aria-expanded="open === {{ $i }}" @click="tap({{ $i }}, $event)" @keydown.arrow-down.prevent="open = {{ $i }}" @endif>{{ $link['label'] }}</a>

                    @if ($hasPanel && $link['mega'])
                        <div class="ce-mm__panel" x-show="open === {{ $i }}" x-cloak x-transition.opacity.duration.150ms @mouseenter="hover({{ $i }})">
                            <div @class(['ce-mm__inner', 'ce-mm__inner--feature' => $link['mega']['layout'] === 'feature'])>
                                @if ($link['mega']['layout'] === 'feature' && ! empty($link['mega']['images']))
                                    @php $feature = $link['mega']['images'][0]; @endphp
                                    <a href="{{ $feature['url'] ?? $link['url'] }}" class="ce-mm__feature">
                                        <img src="{{ $feature['src'] }}" alt="{{ $feature['title'] }}" loading="lazy">
                                    </a>
                                @endif
                                <div class="ce-mm__cols">
                                    @foreach ($columnsOf($link) as $column)
                                        <div class="ce-mm__col">
                                            @if ($column['label'])
                                                <a href="{{ $column['url'] }}" class="ce-mm__heading">{{ $column['label'] }}</a>
                                            @endif
                                            <ul class="ce-mm__links">
                                                @foreach ($column['children'] as $child)
                                                    <li><a href="{{ $child['url'] }}">{{ $child['label'] }}</a></li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    @endforeach
                                    @if ($link['mega']['layout'] === 'feature')
                                        <div class="ce-mm__col"><a href="{{ $link['url'] }}" class="ce-mm__more">Tout voir · {{ $link['label'] }}</a></div>
                                    @elseif (! empty($link['mega']['images']))
                                        <div class="ce-mm__col ce-mm__col--images">
                                            @foreach ($link['mega']['images'] as $image)
                                                <a href="{{ $image['url'] ?? $link['url'] }}" class="ce-mm-card">
                                                    <img src="{{ $image['src'] }}" alt="" loading="lazy">
                                                    @if ($image['title'])<span>{{ $image['title'] }}</span>@endif
                                                </a>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                                <button type="button" class="ce-mm__close" @click="close()" aria-label="Fermer le menu">
                                    <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" aria-hidden="true"><path d="M5 5l14 14M19 5L5 19"/></svg>
                                </button>
                            </div>
                        </div>
                    @elseif ($hasPanel)
                        <div class="ce-mm__drop" x-show="open === {{ $i }}" x-cloak x-transition.opacity.duration.150ms>
                            @foreach ($link['children'] as $child)
                                <a href="{{ $child['url'] }}">{{ $child['label'] }}</a>
                                @foreach ($child['children'] as $grandchild)
                                    <a href="{{ $grandchild['url'] }}" class="ce-mm__drop-sub">{{ $grandchild['label'] }}</a>
                                @endforeach
                            @endforeach
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    </nav>
@endif
