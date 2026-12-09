{{-- Ctrl K search: live results (orders, products, customers…), arrows + Enter to open. --}}
<div class="relative" x-data="{
        active: -1,
        links() { return [...$el.querySelectorAll('[data-result]')] },
        move(step) { const l = this.links(); if (!l.length) return; this.active = (this.active + step + l.length) % l.length; l[this.active].scrollIntoView({ block: 'nearest' }) },
        go() { const l = this.links(); (l[this.active] ?? l[0])?.click() },
     }"
     @click.outside="$wire.q !== '' && ($wire.q = '')">
    <label @class([
        'flex h-9 items-center gap-2 rounded-[10px] border px-2.5 text-sm',
        'border-white/10 bg-white/[.08] text-white/60 focus-within:border-white/30' => $dark,
        'h-11 rounded-xl border-line text-ink-subdued' => ! $dark,
    ])>
        <flux:icon.magnifying-glass variant="micro" class="size-4 shrink-0" />
        <input id="{{ $dark ? 'admin-search' : 'admin-search-mobile' }}" type="search" wire:model.live.debounce.250ms="q" maxlength="100"
               placeholder="Rechercher" autocomplete="off" aria-label="Rechercher dans l'administration"
               @input="active = -1"
               @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)" @keydown.enter.prevent="go()"
               @keydown.escape="$wire.q = ''; $el.blur()"
               @class(['w-full bg-transparent outline-none', 'text-white placeholder:text-white/55' => $dark, 'text-ink' => ! $dark])>
        @if ($dark)<kbd class="shrink-0 font-sans text-[11px] text-white/45">Ctrl K</kbd>@endif
    </label>

    @if (trim($q) !== '')
        <div @class(['z-50 max-h-[70vh] overflow-y-auto rounded-xl bg-white p-1.5 text-ink', 'absolute left-0 top-11 w-[min(420px,calc(100vw-24px))] shadow-popover' => $dark, 'mt-2' => ! $dark])>
            @forelse ($groups as $group)
                <p class="px-2 pb-1 pt-2 text-xs font-semibold text-ink-subdued">{{ $group['label'] }}</p>
                @if ($group['label'] === 'Trop de recherches')
                    <p class="px-2 pb-2 text-sm">Patientez une minute avant de rechercher à nouveau.</p>
                @endif
                @foreach ($group['items'] as $item)
                    <a href="{{ $item['url'] }}" wire:navigate data-result
                       @mouseenter="active = links().indexOf($el)"
                       :class="links().indexOf($el) === active && 'bg-surface-selected'"
                       class="flex items-center gap-2.5 rounded-lg px-2 py-1.5 hover:bg-surface-hover">
                        <span class="flex size-7 shrink-0 items-center justify-center rounded-lg bg-surface-selected">
                            <flux:icon :name="$item['icon']" variant="micro" class="size-4 text-ink-subdued" />
                        </span>
                        <span class="min-w-0">
                            <span class="block truncate text-sm font-medium">{{ $item['title'] }}</span>
                            <span class="block truncate text-xs text-ink-subdued">{{ $item['meta'] }}</span>
                        </span>
                    </a>
                @endforeach
            @empty
                <div class="px-2 py-6 text-center text-sm text-ink-subdued">Aucun résultat pour « {{ $q }} »</div>
            @endforelse
        </div>
    @endif
</div>
