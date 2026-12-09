{{-- Default storefront header (used when no header template is active). --}}
    @if (! empty($theme['announcement']))
        <div class="bg-[var(--store-primary)] px-4 py-2 text-center text-xs font-medium tracking-wide text-white">{{ $theme['announcement'] }}</div>
    @endif

    <header class="sticky top-0 z-30 border-b border-black/[.06] bg-[var(--store-bg)]/95 backdrop-blur" x-data="{ open: false, search: false }" @keydown.escape="search = false; open = false">
        <div class="mx-auto grid h-16 max-w-7xl grid-cols-[1fr_auto_1fr] items-center gap-4 px-4 sm:px-6 md:h-20">
            <div class="flex items-center">
                <button type="button" class="-ml-2 p-2 md:hidden" @click="open = true" aria-label="Ouvrir le menu"><flux:icon.bars-3 class="size-6" /></button>
                <nav class="hidden items-center gap-7 text-[15px] md:flex" aria-label="Menu principal">
                    @foreach ($mainMenu as $link)
                        @if (empty($link['children']))
                            <a href="{{ $link['url'] }}" @class(['py-2 hover:underline hover:underline-offset-8', 'underline underline-offset-8' => url($link['url']) === url()->current()])>{{ $link['label'] }}</a>
                        @else
                            <div class="relative" x-data="{ sub: false }" @mouseenter="sub = true" @mouseleave="sub = false">
                                <a href="{{ $link['url'] }}" class="flex items-center gap-1 py-2">{{ $link['label'] }} <flux:icon.chevron-down variant="micro" class="size-4" /></a>
                                <div x-show="sub" x-cloak x-transition.opacity class="absolute left-0 top-full z-40 min-w-52 rounded-xl bg-white p-2 shadow-xl ring-1 ring-black/5">
                                    @foreach ($link['children'] as $child)
                                        <a href="{{ $child['url'] }}" class="block rounded-lg px-3 py-2 text-sm hover:bg-black/5">{{ $child['label'] }}</a>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    @endforeach
                </nav>
            </div>

            <a href="{{ route('home') }}" class="font-heading justify-self-center text-xl font-bold tracking-tight md:text-2xl">
                @if ($store['logo'])
                    <img src="{{ Storage::url($store['logo']) }}" alt="{{ $store['name'] }}" class="h-9 w-auto md:h-11">
                @else
                    {{ $store['name'] }}
                @endif
            </a>

            <div class="flex items-center justify-end gap-0.5">
                <button type="button" @click="search = true; $nextTick(() => $refs.q.focus())" class="rounded-full p-2.5 hover:bg-black/5" aria-label="Rechercher"><flux:icon.magnifying-glass class="size-5" /></button>
                <a href="{{ url('/compte') }}" class="hidden rounded-full p-2.5 hover:bg-black/5 sm:block" aria-label="Mon compte"><flux:icon.user class="size-5" /></a>
                <a href="{{ url('/panier') }}" class="relative rounded-full p-2.5 hover:bg-black/5" aria-label="Panier">
                    <flux:icon.shopping-bag class="size-5" />
                    @isset($cartCount)
                        @if ($cartCount > 0)<span class="absolute right-0.5 top-0.5 flex size-4 items-center justify-center rounded-full bg-[var(--store-primary)] text-[10px] font-bold text-white">{{ $cartCount }}</span>@endif
                    @endisset
                </a>
            </div>
        </div>

        {{-- Search overlay --}}
        <div x-show="search" x-cloak x-transition.opacity class="absolute inset-x-0 top-0 z-40 border-b border-black/5 bg-[var(--store-bg)] shadow-lg">
            <form action="{{ route('search') }}" method="GET" class="mx-auto flex h-16 max-w-3xl items-center gap-3 px-4 md:h-20" role="search">
                <flux:icon.magnifying-glass class="size-5 text-black/50" />
                <input x-ref="q" type="search" name="q" maxlength="100" placeholder="Rechercher des produits…" class="h-full flex-1 bg-transparent text-lg outline-none" aria-label="Rechercher">
                <button type="button" @click="search = false" class="rounded-full p-2 hover:bg-black/5" aria-label="Fermer"><flux:icon.x-mark class="size-5" /></button>
            </form>
        </div>

        {{-- Mobile drawer --}}
        <div x-show="open" x-cloak class="fixed inset-0 z-50 md:hidden">
            <div class="absolute inset-0 bg-black/40" @click="open = false" x-transition.opacity></div>
            <nav x-show="open" x-transition:enter="transition duration-200" x-transition:enter-start="-translate-x-full" x-transition:leave="transition duration-150" x-transition:leave-end="-translate-x-full"
                 class="absolute inset-y-0 left-0 flex w-80 max-w-[85vw] flex-col bg-white p-6 shadow-xl" aria-label="Menu mobile">
                <button type="button" class="mb-6 self-end p-1" @click="open = false" aria-label="Fermer le menu"><flux:icon.x-mark class="size-6" /></button>
                @foreach ($mainMenu as $link)
                    <a href="{{ $link['url'] }}" class="border-b border-black/5 py-3 text-lg">{{ $link['label'] }}</a>
                    @foreach ($link['children'] as $child)
                        <a href="{{ $child['url'] }}" class="border-b border-black/5 py-2.5 pl-4 text-black/70">{{ $child['label'] }}</a>
                    @endforeach
                @endforeach
                <a href="{{ url('/compte') }}" class="mt-auto flex items-center gap-2 pt-6 text-sm"><flux:icon.user class="size-5" /> Mon compte</a>
            </nav>
        </div>
    </header>

