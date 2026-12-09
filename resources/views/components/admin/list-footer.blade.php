{{-- Bottom of an admin list: « Afficher 10 · 50 · 100 », the range shown and the pages. <x-admin.list-footer :paginator="$products" /> --}}
@props(['paginator', 'options' => [10, 50, 100]])

<div {{ $attributes->class('flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-t border-line px-3 py-2') }}>
    <div class="flex items-center gap-2 text-sm text-ink-subdued">
        <span>Afficher</span>
        <div class="flex rounded-lg bg-surface-selected p-0.5" role="group" aria-label="Nombre par page">
            @foreach ($options as $size)
                @php $on = $paginator->perPage() === $size; @endphp
                <button type="button" wire:click="$set('perPage', {{ $size }})" aria-pressed="{{ $on ? 'true' : 'false' }}"
                        @class(['h-7 min-w-9 rounded-md px-2 text-xs font-semibold tabular-nums transition', 'bg-white text-ink shadow-card' => $on, 'text-ink-subdued hover:text-ink' => ! $on])>
                    {{ $size }}
                </button>
            @endforeach
        </div>
        @if ($paginator->total())
            <span class="tabular-nums">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} sur {{ number_format($paginator->total(), 0, ',', ' ') }}</span>
        @endif
    </div>
    @if ($paginator->hasPages())
        <div>{{ $paginator->links() }}</div>
    @endif
</div>
