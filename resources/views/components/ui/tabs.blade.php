{{-- Index-table tabs (Tous · Actifs · …). <x-ui.tabs :tabs="['all' => 'Tous']" model="tab" /> --}}
@props(['tabs' => [], 'model' => 'tab', 'current' => null])

<div {{ $attributes->class('flex items-center gap-1 overflow-x-auto px-2 py-1.5 [scrollbar-width:none]') }}>
    @foreach ($tabs as $key => $label)
        <button type="button" wire:click="$set('{{ $model }}', '{{ $key }}')"
                @class([
                    'whitespace-nowrap rounded-full px-3 py-1.5 text-sm font-medium transition',
                    'bg-[#ebebeb] text-ink' => (string) $current === (string) $key,
                    'text-ink-subdued hover:bg-surface-hover hover:text-ink' => (string) $current !== (string) $key,
                ])>{{ $label }}</button>
    @endforeach
</div>
