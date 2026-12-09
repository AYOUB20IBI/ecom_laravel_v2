{{-- Admin layout (new Shopify style): dark sidebar, content in a rounded panel; mobile header + floating bottom bar. --}}
@php
    $store = \App\Models\Setting::group('store');
    $storeIcon = ($store['icon'] ?? null) ?: ($store['logo'] ?? null);
    $storeIconUrl = $storeIcon ? \Illuminate\Support\Facades\Storage::disk('public')->url($storeIcon) : null;
    $storeIconFit = ($store['icon'] ?? null) ? 'object-cover' : 'object-contain p-0.5';
    $storeInitials = collect(preg_split('/\s+/', trim($store['name'] ?? 'Boutique')))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: 'B';
    $toFulfil = auth()->user()->can('orders')
        ? \App\Models\Order::query()->open()->where('fulfillment_status', 'unfulfilled')->count()
        : 0;
@endphp
<!DOCTYPE html>
<html lang="fr">
    <head>
        @include('partials.head')
    </head>
    <body class="admin-ui min-h-screen bg-bg font-sans lg:bg-black text-ink antialiased"
          x-data="{ sidebar: false, collapsed: $persist(false).as('admin-sidebar-collapsed'), search: false }"
          @keydown.window.ctrl.k.prevent="if (window.innerWidth >= 1024) { collapsed = false; $nextTick(() => document.getElementById('admin-search')?.focus()) } else { search = true; $nextTick(() => document.getElementById('admin-search-mobile')?.focus()) }"
          @keydown.window.meta.k.prevent="if (window.innerWidth >= 1024) { collapsed = false; $nextTick(() => document.getElementById('admin-search')?.focus()) } else { search = true; $nextTick(() => document.getElementById('admin-search-mobile')?.focus()) }">

        {{-- ===== Mobile header ===== --}}
        <header class="fixed inset-x-0 top-0 z-30 flex h-[calc(3.5rem+env(safe-area-inset-top))] items-center gap-3 border-b border-black/[.04] bg-bg/95 px-4 pt-[env(safe-area-inset-top)] backdrop-blur lg:hidden">
            <a href="{{ route('admin.home') }}" wire:navigate class="flex min-w-0 items-center gap-2.5">
                @if ($storeIconUrl)
                    <img src="{{ $storeIconUrl }}" alt="" class="size-8 shrink-0 rounded-[10px] bg-white {{ $storeIconFit }}">
                @else
                    <span class="flex size-8 shrink-0 items-center justify-center rounded-[10px] bg-[#4bb543] text-xs font-bold text-white">{{ $storeInitials }}</span>
                @endif
                <span class="truncate text-sm font-semibold text-ink">{{ $store['name'] }}</span>
            </a>
            <button type="button" @click="search = true; $nextTick(() => document.getElementById('admin-search-mobile')?.focus())"
                    class="ml-auto flex size-9 shrink-0 items-center justify-center rounded-full bg-white shadow-card" aria-label="Rechercher">
                <flux:icon.magnifying-glass class="size-5 text-ink-subdued" />
            </button>
        </header>

        {{-- ===== Sidebar (dark) ===== --}}
        <div x-show="sidebar" x-cloak x-transition.opacity class="fixed inset-0 z-40 bg-black/50 lg:hidden" @click="sidebar = false"></div>
        <aside class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col bg-black text-white transition-[transform,width] duration-200 lg:translate-x-0"
               :class="{ 'translate-x-0': sidebar, 'lg:w-[60px]': collapsed, 'lg:w-60': !collapsed }"
               aria-label="Barre latérale">
            @include('partials.admin-nav', ['store' => $store, 'storeInitials' => $storeInitials, 'storeIconUrl' => $storeIconUrl, 'storeIconFit' => $storeIconFit, 'toFulfil' => $toFulfil])
        </aside>

        {{-- ===== Content panel ===== --}}
        <main class="min-h-screen pb-[calc(6rem+env(safe-area-inset-bottom))] pt-[calc(3.5rem+env(safe-area-inset-top))] transition-[padding] duration-200 lg:py-1 lg:pr-1"
              :class="collapsed ? 'lg:pl-[60px]' : 'lg:pl-60'">
            <div class="bg-bg lg:min-h-[calc(100vh-8px)] lg:rounded-2xl">
                {{ $slot }}
            </div>
        </main>

        {{-- ===== Mobile bottom bar ===== --}}
        @php
            $tabs = array_values(array_filter([
                ['Accueil', 'home', 'admin.home', 'admin.home', null],
                ['Commandes', 'inbox', 'admin.orders.index', 'admin.orders.*', 'orders'],
                ['Produits', 'tag', 'admin.products.index', 'admin.products.*', 'products'],
            ], fn ($t) => ! $t[4] || auth()->user()->can($t[4])));
        @endphp
        <nav class="pointer-events-none fixed inset-x-0 bottom-[calc(0.75rem+env(safe-area-inset-bottom))] z-30 flex items-center justify-center gap-2 px-3 lg:hidden [&>*]:pointer-events-auto" aria-label="Navigation mobile">
            <livewire:admin.notification-bell :dark="false" :mobile="true" />
            <div class="flex items-center gap-1 rounded-full bg-white/95 p-1.5 shadow-popover backdrop-blur">
                @foreach ($tabs as [$label, $icon, $route, $match])
                    @php $on = request()->routeIs($match); @endphp
                    <a href="{{ route($route) }}" wire:navigate aria-label="{{ $label }}"
                       @class(['flex h-10 w-12 items-center justify-center rounded-full', 'bg-surface-selected text-ink' => $on, 'text-ink-subdued' => ! $on])>
                        <flux:icon :name="$icon" :variant="$on ? 'solid' : 'outline'" class="size-5" />
                    </a>
                @endforeach
                <button type="button" @click="sidebar = true" class="flex h-10 w-12 items-center justify-center rounded-full text-ink-subdued" aria-label="Menu">
                    <flux:icon.bars-3 class="size-5" />
                </button>
            </div>
            <a href="{{ route('profile.edit') }}" wire:navigate class="flex size-12 items-center justify-center rounded-full bg-white/95 shadow-popover backdrop-blur" aria-label="Profil">
                <x-admin.avatar :user="auth()->user()" />
            </a>
        </nav>

        {{-- ===== Mobile search sheet ===== --}}
        <div x-show="search" x-cloak class="fixed inset-0 z-50 bg-black/40 lg:hidden" @click.self="search = false" @keydown.escape.window="search = false">
            <div class="mx-3 mt-3 rounded-2xl bg-white p-3 shadow-popover">
                <livewire:admin.global-search :dark="false" />
            </div>
        </div>

        <livewire:admin.background-tasks />
        <x-ui.toast />
        @fluxScripts
    </body>
</html>
