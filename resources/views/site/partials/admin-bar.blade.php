{{-- Barre d'administration (équipe connectée seulement), b7al Shopify / WordPress. Masquable pour la session. --}}
@if ($adminBar = \App\Support\AdminBar::data())
    <div x-data="{ hidden: sessionStorage.getItem('ce-admin-bar') === 'hidden' }" x-show="! hidden" x-cloak
         x-effect="const h = hidden; $nextTick(() => document.documentElement.style.setProperty('--ce-admin-bar', h ? '0px' : $el.offsetHeight + 'px'))"
         class="ce-admin-bar relative z-40 bg-[#1a1a1a] text-[13px] text-white" data-admin-bar>
        <div class="mx-auto flex min-h-11 max-w-[1440px] flex-wrap items-center gap-x-3 gap-y-1.5 px-4 py-1.5">
            <a href="{{ route('admin.home') }}" class="inline-flex items-center gap-1.5 font-semibold hover:underline">
                <flux:icon.arrow-left variant="micro" class="size-4" /> Administration
            </a>
            @if ($adminBar['private'])
                <span class="rounded-full bg-[#ffd79d] px-2 py-0.5 text-xs font-semibold text-[#5e4200]">Boutique privée</span>
            @endif

            <div class="ml-auto flex flex-wrap items-center gap-2">
                @foreach ($adminBar['actions'] as $action)
                    <a href="{{ $action['url'] }}" class="inline-flex h-8 items-center gap-1.5 rounded-lg bg-white px-3 font-semibold text-[#1a1a1a] hover:bg-white/90">
                        <flux:icon :name="$action['icon']" variant="micro" class="size-4" />
                        {{ $action['label'] }}
                    </a>
                @endforeach
                <a href="{{ route('admin.theme.index') }}" class="inline-flex h-8 items-center rounded-lg px-3 font-medium text-white/85 hover:bg-white/10 hover:text-white">Boutique en ligne</a>
                <span class="hidden text-white/60 sm:inline">{{ $adminBar['user']->name }}</span>
                <button type="button" class="inline-flex size-8 items-center justify-center rounded-lg text-white/70 hover:bg-white/10 hover:text-white"
                        @click="hidden = true; sessionStorage.setItem('ce-admin-bar', 'hidden')"
                        aria-label="Masquer la barre d'administration" title="Masquer (jusqu'à la fermeture de l'onglet)">
                    <flux:icon.x-mark variant="micro" class="size-4" />
                </button>
            </div>
        </div>
    </div>
@endif
