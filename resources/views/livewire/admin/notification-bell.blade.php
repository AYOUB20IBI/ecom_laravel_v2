@php
    $icons = ['order' => 'inbox', 'stock' => 'archive-box', 'review' => 'star', 'return' => 'arrow-uturn-left', 'confirmation' => 'phone', 'feed' => 'arrow-path'];
@endphp
<div @class(['relative' => ! $mobile]) x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false" wire:poll.30s.visible>
    <button type="button" @click="open = !open" :aria-expanded="open"
            aria-label="Notifications{{ $unread ? ' ('.$unread.' non lues)' : '' }}"
            @class([
                'relative flex items-center justify-center',
                'rounded-lg p-1.5 text-white/70 hover:bg-white/10 hover:text-white' => $dark,
                'size-9 rounded-full bg-white shadow-card' => ! $dark && ! $mobile,
                'size-12 rounded-full bg-white/95 text-ink-subdued shadow-popover backdrop-blur' => $mobile,
            ])>
        <flux:icon.bell variant="outline" class="size-5" />
        @if ($unread)
            <span class="absolute -right-0.5 -top-0.5 z-10 flex h-4 min-w-4 items-center justify-center rounded-full bg-critical px-1 text-[10px] font-semibold leading-none text-white">{{ $unread > 99 ? '99+' : $unread }}</span>
        @endif
    </button>

    <div x-show="open" x-cloak x-transition.opacity.duration.100ms
         @class([
             'z-50 overflow-hidden rounded-xl bg-white text-ink shadow-popover',
             'absolute top-10 w-[min(380px,calc(100vw-24px))]' => ! $mobile,
             'left-0' => $dark && ! $mobile, 'right-0' => ! $dark && ! $mobile,
             'fixed inset-x-3 bottom-[calc(4.5rem+env(safe-area-inset-bottom))] rounded-2xl' => $mobile,
         ])>
        <div class="flex items-center justify-between border-b border-line px-4 py-2.5">
            <p class="text-sm font-semibold">Notifications</p>
            @if ($unread)
                <button type="button" wire:click="markAllRead" class="text-xs font-medium text-ink-link hover:underline">Tout marquer comme lu</button>
            @endif
        </div>

        @if ($notifications->isEmpty())
            <div class="px-4 py-8 text-center">
                <flux:icon.bell variant="outline" class="mx-auto size-6 text-ink-disabled" />
                <p class="mt-2 text-sm font-medium">Aucune notification</p>
                <p class="mt-0.5 text-xs text-ink-subdued">Nouvelles commandes, stock faible et avis apparaîtront ici.</p>
            </div>
        @else
            <ul class="max-h-[60vh] divide-y overscroll-contain divide-line overflow-y-auto">
                @foreach ($notifications as $notification)
                    @php $data = $notification->data; @endphp
                    <li wire:key="n-{{ $notification->id }}">
                        <button type="button" wire:click="visit('{{ $notification->id }}')"
                                @class(['flex w-full items-start gap-3 px-4 py-3 text-left hover:bg-surface-hover', 'bg-info-bg/40' => ! $notification->read_at])>
                            <span class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-lg bg-surface-selected">
                                <flux:icon :name="$icons[$data['kind'] ?? ''] ?? 'bell'" variant="micro" class="size-4 text-ink-subdued" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span @class(['block truncate text-sm', 'font-semibold' => ! $notification->read_at])>{{ $data['title'] ?? '' }}</span>
                                @if (! empty($data['body']))
                                    <span class="block truncate text-xs text-ink-subdued">{{ $data['body'] }}</span>
                                @endif
                                <span class="mt-0.5 block text-[11px] text-ink-subdued">{{ $notification->created_at->diffForHumans() }}</span>
                            </span>
                            @unless ($notification->read_at)
                                <span class="mt-2 size-2 shrink-0 rounded-full bg-ink-link" aria-label="Non lue"></span>
                            @endunless
                        </button>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
