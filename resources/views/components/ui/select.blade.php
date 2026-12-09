{{--
    Styled dropdown (never a native <select>).
    <x-ui.select wire:model.live="status" :options="['active' => 'Actif', 'draft' => 'Brouillon']" label="Statut" />
--}}
@props([
    'options' => [],
    'label' => null,
    'placeholder' => 'Sélectionner',
    'help' => null,
    'error' => null,
    'labelHidden' => false,
    'chip' => false, // grey pill (filter bars), auto width
])

@php
    $model = $attributes->whereStartsWith('wire:model')->first();
    $id = 'sel-'.($model ? str_replace('.', '-', $model) : uniqid());
    $message = $error ?? ($model ? $errors->first($model) : null);
    $items = collect($options)->map(fn ($label, $value) => ['value' => (string) $value, 'label' => (string) $label])->values();
@endphp

<div {{ $attributes->only('class')->class('space-y-1') }}
     x-data="{
        open: false,
        value: null,
        items: @js($items),
        active: -1,
        get selected() { return this.items.find(i => i.value === String(this.value ?? '')) },
        choose(item) { this.value = item.value; this.open = false; this.$refs.trigger.focus() },
        toggle() { this.open = !this.open; if (this.open) this.active = Math.max(0, this.items.findIndex(i => i.value === String(this.value ?? ''))) },
        move(d) { if (!this.open) return this.toggle(); this.active = (this.active + d + this.items.length) % this.items.length },
     }"
     x-modelable="value"
     {{ $attributes->whereStartsWith('wire:model') }}
     @click.outside="if (! document.getElementById(@js($id.'-list'))?.contains($event.target)) open = false"
     @keydown.escape.stop="open = false">
    @if ($label)
        <label for="{{ $id }}" @class(['block text-sm text-ink', 'sr-only' => $labelHidden])>{{ $label }}</label>
    @endif

    <div class="relative">
        <button type="button" id="{{ $id }}" x-ref="trigger"
                @click="toggle()" :class="open && @js(! $chip) ? 'border-[#1a1a1a]! shadow-[0_0_0_3px_rgba(0,0,0,0.08)]' : ''" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)"
                @keydown.enter.prevent="open && items[active] ? choose(items[active]) : toggle()"
                :aria-expanded="open" aria-haspopup="listbox"
                @class([
                    'flex items-center justify-between gap-2 text-left text-sm text-ink focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ink-link',
                    'field-box h-9 w-full px-3' => ! $chip,
                    'h-8 w-full rounded-full bg-[#ebebeb] px-3 font-medium hover:bg-[#e0e0e0]' => $chip,
                    'border-critical!' => $message,
                ])>
            <span class="truncate" :class="selected ? '' : 'text-ink-subdued'" x-text="selected ? selected.label : @js($placeholder)"></span>
            <flux:icon.chevron-up-down variant="micro" class="size-4 shrink-0 text-ink-subdued" />
        </button>

        {{-- Teleported to <body> and anchored to the button: never clipped by a card (overflow-hidden) or a table. --}}
        <template x-teleport="body">
        <ul x-show="open" x-cloak x-transition.opacity.duration.100ms role="listbox" id="{{ $id }}-list"
            x-anchor.bottom-start.offset.4="$refs.trigger" :style="{ width: Math.max($refs.trigger.offsetWidth, 160) + 'px' }"
            class="z-[200] max-h-64 overflow-auto rounded-xl bg-white p-1.5 shadow-popover">
            <template x-for="(item, index) in items" :key="item.value">
                <li role="option" :aria-selected="item.value === String(value ?? '')"
                    @click="choose(item)" @mouseenter="active = index"
                    class="flex cursor-pointer items-center justify-between gap-2 rounded-lg px-2 py-1.5 text-sm text-ink"
                    :class="{ 'bg-[#f1f1f1]': active === index, 'font-semibold': item.value === String(value ?? '') }">
                    <span x-text="item.label"></span>
                    <flux:icon.check variant="micro" class="size-4" x-show="item.value === String(value ?? '')" />
                </li>
            </template>
        </ul>
        </template>
    </div>

    @if ($message)
        <p class="text-sm text-critical-ink">{{ $message }}</p>
    @elseif ($help)
        <p class="text-sm text-ink-subdued">{{ $help }}</p>
    @endif
</div>
