{{--
    Champ heure stylé: saisie libre (HH:MM) + liste toutes les 30 min. Jamais le sélecteur natif.
    <x-ui.time-picker label="Heure de début" wire:model="startsTime" />  → valeur `H:i`
--}}
@props(['label' => null, 'help' => null, 'error' => null, 'labelHidden' => false, 'step' => 30])

@php
    $model = $attributes->whereStartsWith('wire:model')->first();
    $id = $attributes->get('id', 'tp-'.($model ? str_replace('.', '-', $model) : uniqid()));
    $message = $error ?? ($model ? $errors->first($model) : null);
    $slots = collect(range(0, 24 * 60 - 1, max(5, (int) $step)))->map(fn ($m) => sprintf('%02d:%02d', intdiv($m, 60), $m % 60))->all();
@endphp

<div {{ $attributes->only('class')->class('space-y-1') }}
     x-data="{
        open: false,
        value: '',
        text: '',
        slots: @js($slots),
        init() { this.$watch('value', v => this.text = v || ''); this.text = this.value || '' },
        // Accepts 9, 930, 9:30, 9h30, 09.30 → 09:30
        commit() {
            const m = /^(\d{1,2})(?:[:hH.\s]?(\d{2}))?$/.exec(this.text.trim());
            if (this.text.trim() === '') { this.value = ''; return }
            if (m && +m[1] < 24 && +(m[2] ?? 0) < 60) { this.value = String(+m[1]).padStart(2, '0') + ':' + (m[2] ?? '00') }
            this.text = this.value || '';
        },
        choose(slot) { this.value = slot; this.text = slot; this.open = false },
        pos: '',
        // Fixed position so the list is never clipped by a card.
        place() {
            if (!this.open) return;
            const r = this.$refs.box.getBoundingClientRect();
            const h = 232;
            const top = r.bottom + h + 8 > window.innerHeight && r.top > h ? r.top - h - 4 : r.bottom + 4;
            this.pos = `top:${top}px;left:${r.left}px;width:${r.width}px`;
        },
        show() {
            this.open = true;
            this.place();
            this.$nextTick(() => {
                const near = this.slots.findIndex(s => s >= (this.value || '09:00'));
                this.$refs.list?.children[Math.max(0, near)]?.scrollIntoView({ block: 'center' });
            });
        },
     }"
     x-modelable="value"
     {{ $attributes->whereStartsWith('wire:model') }}
     @click.outside="if (open) { open = false; commit() }" @keydown.escape.stop="open = false"
     @scroll.window="place()" @resize.window="place()">
    @if ($label)
        <label for="{{ $id }}" @class(['block text-sm text-ink', 'sr-only' => $labelHidden])>{{ $label }}</label>
    @endif

    <div class="relative">
        <div x-ref="box" @class(['field-box flex h-9 items-center gap-2 px-3', 'border-critical!' => $message])
             :class="open ? 'border-[#1a1a1a]! shadow-[0_0_0_3px_rgba(0,0,0,0.08)]' : ''">
            <flux:icon.clock variant="micro" class="size-4 shrink-0 text-ink-subdued" />
            <input id="{{ $id }}" type="text" inputmode="numeric" autocomplete="off" maxlength="5" placeholder="HH:MM"
                   x-model="text" @focus="show()" @blur="commit()" @keydown.enter.prevent="commit(); open = false"
                   class="w-full bg-transparent text-sm tabular-nums text-ink outline-none placeholder:text-ink-disabled">
            <button type="button" tabindex="-1" @click="open ? open = false : show()" class="text-ink-subdued" aria-label="Choisir une heure">
                <flux:icon.chevron-down variant="micro" class="size-4" />
            </button>
        </div>

        <ul x-show="open" x-cloak x-ref="list" role="listbox" x-transition.opacity.duration.100ms
            class="fixed z-[60] max-h-56 overflow-auto rounded-xl bg-white p-1.5 shadow-popover" :style="pos">
            <template x-for="slot in slots" :key="slot">
                <li role="option" :aria-selected="slot === value" @mousedown.prevent="choose(slot)"
                    class="flex cursor-pointer items-center justify-between rounded-lg px-2 py-1.5 text-sm tabular-nums text-ink hover:bg-[#f1f1f1]"
                    :class="slot === value ? 'font-semibold' : ''">
                    <span x-text="slot"></span>
                    <flux:icon.check variant="micro" class="size-4" x-show="slot === value" />
                </li>
            </template>
        </ul>
    </div>

    @if ($message)
        <p class="flex items-center gap-1 text-sm text-critical-ink"><flux:icon.exclamation-circle variant="micro" class="size-4" /> {{ $message }}</p>
    @elseif ($help)
        <p class="text-sm text-ink-subdued">{{ $help }}</p>
    @endif
</div>
