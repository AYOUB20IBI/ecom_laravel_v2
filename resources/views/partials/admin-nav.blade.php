{{-- Dark sidebar (new Shopify admin). Collapsible on desktop (Alpine `collapsed` on <body>). --}}
@php
    $user = auth()->user();
    $nav = [
        ['label' => 'Accueil', 'icon' => 'home', 'route' => 'admin.home', 'match' => 'admin.home', 'can' => null],
        ['label' => 'Commandes', 'icon' => 'inbox', 'route' => 'admin.orders.index', 'match' => ['admin.orders.*', 'admin.draft-orders.*', 'admin.returns.*'], 'can' => 'orders', 'badge' => $toFulfil ?: null, 'children' => [
            ['label' => 'Brouillons', 'route' => 'admin.draft-orders.index', 'match' => 'admin.draft-orders.*'],
            ['label' => 'Retours', 'route' => 'admin.returns.index', 'match' => 'admin.returns.*'],
        ]],
        ['label' => 'Produits', 'icon' => 'tag', 'route' => 'admin.products.index', 'match' => 'admin.products.*', 'can' => 'products', 'children' => [
            ['label' => 'Collections', 'route' => 'admin.collections.index', 'match' => 'admin.collections.*'],
            ['label' => 'Stock', 'route' => 'admin.inventory.index', 'match' => 'admin.inventory.*'],
            ['label' => 'Avis', 'route' => 'admin.reviews.index', 'match' => 'admin.reviews.*'],
            ['label' => 'Tâches planifiées', 'route' => 'admin.scheduled-imports.index', 'match' => 'admin.scheduled-imports.*'],
        ]],
        ['label' => 'Clients', 'icon' => 'user', 'route' => 'admin.customers.index', 'match' => 'admin.customers.*', 'can' => 'customers'],
        ['label' => 'Réductions', 'icon' => 'receipt-percent', 'route' => 'admin.discounts.index', 'match' => ['admin.discounts.*', 'admin.gift-cards.*'], 'can' => 'discounts', 'children' => [
            ['label' => 'Cartes cadeaux', 'route' => 'admin.gift-cards.index', 'match' => 'admin.gift-cards.*'],
        ]],
        ['label' => 'Contenu', 'icon' => 'photo', 'route' => 'admin.metaobjects.index', 'match' => ['admin.metaobjects.*', 'admin.blog.*', 'admin.menus.*', 'admin.files.*', 'admin.redirects.*'], 'can' => 'content', 'children' => [
            ['label' => 'Métaobjets', 'route' => 'admin.metaobjects.index', 'match' => 'admin.metaobjects.*'],
            ['label' => 'Fichiers', 'route' => 'admin.files.index', 'match' => 'admin.files.*'],
            ['label' => 'Menus', 'route' => 'admin.menus.index', 'match' => 'admin.menus.*'],
            ['label' => 'Redirections', 'route' => 'admin.redirects.index', 'match' => 'admin.redirects.*'],
            ['label' => 'Articles de blog', 'route' => 'admin.blog.index', 'match' => 'admin.blog.*'],
        ]],
        ['label' => 'Analyses de données', 'icon' => 'chart-bar', 'route' => 'admin.analytics.index', 'match' => 'admin.analytics.*', 'can' => 'analytics'],
    ];
    $base = 'group/item flex h-8 items-center gap-2.5 rounded-lg px-2.5 text-sm font-medium transition-colors';
    $on = 'bg-white/[.16] font-semibold text-white';
    $off = 'text-white/80 hover:bg-white/[.08] hover:text-white';
@endphp

<div class="flex h-full flex-col">
    {{-- Logo + collapse --}}
    <div class="flex h-14 shrink-0 items-center justify-between px-3" :class="collapsed && 'lg:justify-center lg:px-0'">
        <a href="{{ route('admin.home') }}" wire:navigate class="flex items-center gap-2" :class="collapsed && 'lg:hidden'" aria-label="Accueil">
            @if ($storeIconUrl)
                <img src="{{ $storeIconUrl }}" alt="{{ $store['name'] }}" class="size-8 rounded-[10px] bg-white {{ $storeIconFit }}">
            @else
                <span class="flex size-8 items-center justify-center rounded-[10px] bg-brand text-white">
                    <flux:icon.shopping-bag variant="solid" class="size-5" />
                </span>
            @endif
        </a>
        <div class="ml-auto mr-1 hidden lg:block" :class="collapsed && 'lg:!hidden'">
            <livewire:admin.notification-bell :dark="true" />
        </div>
        <button type="button" @click="collapsed = !collapsed" class="hidden rounded-lg p-1.5 text-white/70 hover:bg-white/10 hover:text-white lg:block"
                :aria-label="collapsed ? 'Déplier la barre latérale' : 'Replier la barre latérale'">
            <flux:icon.view-columns variant="outline" class="size-5" />
        </button>
        <button type="button" @click="sidebar = false" class="rounded-lg p-1.5 text-white/70 hover:bg-white/10 lg:hidden" aria-label="Fermer le menu">
            <flux:icon.x-mark class="size-5" />
        </button>
    </div>

    {{-- Search --}}
    <div class="px-3 pb-3" :class="collapsed && 'lg:hidden'">
        <livewire:admin.global-search :dark="true" />
    </div>
    <button type="button" x-show="collapsed" x-cloak @click="collapsed = false; $nextTick(() => document.getElementById('admin-search')?.focus())"
            class="mx-auto mb-3 hidden rounded-lg p-2 text-white/80 hover:bg-white/10 lg:block" aria-label="Rechercher">
        <flux:icon.magnifying-glass class="size-5" />
    </button>

    {{-- Main nav --}}
    <nav class="flex-1 space-y-0.5 overflow-y-auto px-3" :class="collapsed && 'lg:px-2'" aria-label="Navigation principale">
        @foreach ($nav as $entry)
            @continue($entry['can'] && ! $user->can($entry['can']))
            @continue(! Route::has($entry['route']))
            @php
                $active = request()->routeIs(...(array) $entry['match']);
                $childActive = collect($entry['children'] ?? [])->contains(fn ($c) => request()->routeIs($c['match']));
            @endphp

            <a href="{{ route($entry['route']) }}" wire:navigate title="{{ $entry['label'] }}"
               @class([$base, $on => $active && ! $childActive, $off => ! $active || $childActive, 'text-white' => $childActive])
               :class="collapsed && 'lg:justify-center lg:px-0'">
                <flux:icon :name="$entry['icon']" :variant="$active ? 'solid' : 'outline'" class="size-[18px] shrink-0" />
                <span class="truncate" :class="collapsed && 'lg:hidden'">{{ $entry['label'] }}</span>
                @if (! empty($entry['badge']))
                    <span class="ml-auto rounded-full bg-white/15 px-1.5 text-[11px] font-semibold tabular-nums" :class="collapsed && 'lg:hidden'">{{ $entry['badge'] }}</span>
                @endif
            </a>

            @if (! empty($entry['children']) && ($active || $childActive))
                <div class="mb-1 ml-[19px] flex flex-col gap-0.5 border-l border-white/10 pl-3" :class="collapsed && 'lg:hidden'">
                    @foreach ($entry['children'] as $child)
                        @continue(! Route::has($child['route']))
                        @php $isOn = request()->routeIs($child['match']); @endphp
                        <a href="{{ route($child['route']) }}" wire:navigate
                           @class(['flex h-7 items-center rounded-lg px-2 text-sm font-medium', $on => $isOn, 'text-white/65 hover:bg-white/[.08] hover:text-white' => ! $isOn])>
                            {{ $child['label'] }}
                        </a>
                    @endforeach
                </div>
            @endif
        @endforeach

        {{-- Canaux de vente --}}
        @can('content')
            <p class="flex items-center gap-1 px-2.5 pb-1 pt-5 text-xs font-semibold text-white/55" :class="collapsed && 'lg:hidden'">
                Canaux de vente <flux:icon.chevron-right variant="micro" class="size-3.5" />
            </p>
            <div x-show="collapsed" x-cloak class="mx-2 my-3 hidden border-t border-white/10 lg:block"></div>
            @php
                $channelChildren = [
                    ['label' => 'Thèmes', 'route' => 'admin.theme.index', 'match' => 'admin.theme.*'],
                    ['label' => 'Pages', 'route' => 'admin.pages.index', 'match' => 'admin.pages.*'],
                    ['label' => 'Modèles', 'route' => 'admin.page-templates.index', 'match' => 'admin.page-templates.*'],
                    ['label' => 'Audit SEO', 'route' => 'admin.seo-audit', 'match' => 'admin.seo-audit'],
                ];
                $channelOpen = request()->routeIs('admin.theme.*', 'admin.pages.*', 'admin.page-templates.*', 'admin.seo-audit');
                $themeOn = request()->routeIs('admin.theme.index');
            @endphp
            <div class="group/channel relative">
                <a href="{{ route('admin.theme.index') }}" wire:navigate title="Boutique en ligne"
                   @class([$base, $on => $themeOn, $off => ! $themeOn]) :class="collapsed && 'lg:justify-center lg:px-0'">
                    <flux:icon.building-storefront :variant="$themeOn ? 'solid' : 'outline'" class="size-[18px] shrink-0" />
                    <span class="truncate" :class="collapsed && 'lg:hidden'">Boutique en ligne</span>
                </a>
                <a href="{{ url('/') }}" target="_blank" title="Voir la boutique" :class="collapsed && 'lg:hidden'"
                   class="absolute right-1.5 top-1/2 -translate-y-1/2 rounded-md p-1 text-white/60 opacity-0 hover:bg-white/10 hover:text-white group-hover/channel:opacity-100 focus:opacity-100">
                    <flux:icon.eye variant="micro" class="size-4" />
                </a>
            </div>
            @if ($channelOpen)
                <div class="mb-1 ml-[19px] flex flex-col gap-0.5 border-l border-white/10 pl-3" :class="collapsed && 'lg:hidden'">
                    @foreach ($channelChildren as $child)
                        @php $isOn = request()->routeIs($child['match']); @endphp
                        <a href="{{ route($child['route']) }}" wire:navigate
                           @class(['flex h-7 items-center rounded-lg px-2 text-sm font-medium', $on => $isOn, 'text-white/65 hover:bg-white/[.08] hover:text-white' => ! $isOn])>
                            {{ $child['label'] }}
                        </a>
                    @endforeach
                </div>
            @endif
        @endcan
    </nav>

    {{-- Bottom: settings + store / account --}}
    <div class="shrink-0 space-y-0.5 px-3 pb-3 pt-2" :class="collapsed && 'lg:px-2'">
        @can('settings')
            @php $settingsOn = request()->routeIs('admin.settings.*'); @endphp
            <a href="{{ route('admin.settings.general') }}" wire:navigate title="Paramètres"
               @class([$base, $on => $settingsOn, $off => ! $settingsOn]) :class="collapsed && 'lg:justify-center lg:px-0'">
                <flux:icon.cog-6-tooth :variant="$settingsOn ? 'solid' : 'outline'" class="size-[18px] shrink-0" />
                <span :class="collapsed && 'lg:hidden'">Paramètres</span>
            </a>
        @endcan

        <div class="relative flex items-center gap-1" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
            <button type="button" @click="open = !open" class="{{ $base }} {{ $off }} min-w-0 flex-1" :class="collapsed && 'lg:justify-center lg:px-0'" :aria-expanded="open" aria-label="Boutique et compte">
                @if ($storeIconUrl)
                    <img src="{{ $storeIconUrl }}" alt="" class="size-[22px] shrink-0 rounded-md bg-white {{ $storeIconFit }}">
                @else
                    <span class="flex size-[22px] shrink-0 items-center justify-center rounded-md bg-[#4bb543] text-[10px] font-bold text-white">{{ $storeInitials }}</span>
                @endif
                <span class="truncate" :class="collapsed && 'lg:hidden'">{{ $store['name'] }}</span>
            </button>
            <a href="{{ $user->can('orders') ? route('admin.orders.index', ['tab' => 'unfulfilled']) : route('admin.home') }}" wire:navigate
               class="relative rounded-lg p-1.5 text-white/70 hover:bg-white/10 hover:text-white" :class="collapsed && 'lg:hidden'"
               title="{{ $toFulfil ? $toFulfil.' commande(s) à traiter' : 'Aucune notification' }}" aria-label="Notifications">
                <flux:icon.bell variant="outline" class="size-[18px]" />
                @if ($toFulfil)<span class="absolute right-1 top-1 size-2 rounded-full bg-[#e51c00] ring-2 ring-black"></span>@endif
            </a>

            <div x-show="open" x-cloak x-transition.opacity.duration.100ms
                 class="absolute bottom-full left-0 z-50 mb-2 w-64 rounded-xl bg-white p-1.5 text-ink shadow-popover">
                <div class="flex items-center gap-2.5 px-2 py-2">
                    <x-admin.avatar :user="$user" />
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold">{{ $user->name }}</p>
                        <p class="truncate text-xs text-ink-subdued">{{ $user->email }}</p>
                    </div>
                </div>
                <div class="my-1 border-t border-line"></div>
                <a href="{{ url('/') }}" target="_blank" class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-surface-hover">
                    <flux:icon.eye variant="micro" class="size-4 text-ink-subdued" /> Voir la boutique
                </a>
                <a href="{{ route('profile.edit') }}" wire:navigate class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-surface-hover">
                    <flux:icon.user-circle variant="micro" class="size-4 text-ink-subdued" /> Profil
                </a>
                <a href="{{ route('security.edit') }}" wire:navigate class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-surface-hover">
                    <flux:icon.shield-check variant="micro" class="size-4 text-ink-subdued" /> Sécurité
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-surface-hover" data-test="logout-button">
                        <flux:icon.arrow-right-start-on-rectangle variant="micro" class="size-4 text-ink-subdued" /> Se déconnecter
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
