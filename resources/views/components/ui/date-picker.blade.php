{{--
    Sélecteur de date stylé (français, lundi en premier), jamais le calendrier natif.
    <x-ui.date-picker label="Date de début" wire:model.live="startsDate" />  → valeur `Y-m-d`
--}}
@props([
    'label' => null,
    'help' => null,
    'error' => null,
    'labelHidden' => false,
    'placeholder' => 'Choisir une date',
    'min' => null,
    'max' => null,
    'clearable' => true,
])

@php
    $model = $attributes->whereStartsWith('wire:model')->first();
    $id = $attributes->get('id', 'dp-'.($model ? str_replace('.', '-', $model) : uniqid()));
    $message = $error ?? ($model ? $errors->first($model) : null);
@endphp

<div {{ $attributes->only('class')->class('space-y-1') }}
     x-data="datePicker({ min: @js($min), max: @js($max) })"
     x-modelable="value"
     {{ $attributes->whereStartsWith('wire:model') }}
     @click.outside="close()" @keydown.escape.stop="close()"
     @scroll.window="place()" @resize.window="place()">
    @if ($label)
        <label for="{{ $id }}" @class(['block text-sm text-ink', 'sr-only' => $labelHidden])>{{ $label }}</label>
    @endif

    <button type="button" id="{{ $id }}" x-ref="trigger" @click="toggle()" :aria-expanded="open" aria-haspopup="dialog"
            :class="open ? 'border-[#1a1a1a]! shadow-[0_0_0_3px_rgba(0,0,0,0.08)]' : ''"
            @class(['field-box flex h-9 w-full items-center gap-2 px-3 text-left text-sm', 'border-critical!' => $message])>
        <flux:icon.calendar variant="micro" class="size-4 shrink-0 text-ink-subdued" />
        <span class="flex-1 truncate" :class="value ? 'text-ink' : 'text-ink-disabled'" x-text="label() || @js($placeholder)"></span>
        <flux:icon.chevron-down variant="micro" class="size-4 shrink-0 text-ink-subdued" />
    </button>

    <div x-show="open" x-cloak x-transition.opacity.duration.100ms role="dialog" aria-label="Calendrier"
         class="fixed z-[60] rounded-2xl bg-white p-3 shadow-popover" :style="pos">
        <div class="mb-2 flex items-center justify-between">
            <span class="pl-1 text-sm font-semibold capitalize text-ink" x-text="monthTitle()"></span>
            <div class="flex gap-0.5">
                <button type="button" @click="shift(-1)" class="flex size-7 items-center justify-center rounded-full text-ink-subdued hover:bg-[#f1f1f1] hover:text-ink" aria-label="Mois précédent">
                    <flux:icon.chevron-left variant="micro" class="size-4" />
                </button>
                <button type="button" @click="shift(1)" class="flex size-7 items-center justify-center rounded-full text-ink-subdued hover:bg-[#f1f1f1] hover:text-ink" aria-label="Mois suivant">
                    <flux:icon.chevron-right variant="micro" class="size-4" />
                </button>
            </div>
        </div>

        <div class="grid grid-cols-7 text-center">
            <template x-for="(w, i) in weekdays" :key="i">
                <span class="pb-1 text-xs font-medium text-ink-subdued" x-text="w"></span>
            </template>
            <template x-for="d in days()" :key="d.iso">
                <button type="button" @click="pick(d.iso)" :disabled="isDisabled(d.iso)" :aria-label="format(d.iso)" :aria-pressed="d.iso === value"
                        class="mx-auto my-0.5 flex size-9 items-center justify-center rounded-full text-sm tabular-nums transition-colors disabled:cursor-not-allowed disabled:opacity-30"
                        :class="d.iso === value
                            ? 'bg-[#1a1a1a] font-semibold text-white'
                            : [d.outside ? 'text-ink-disabled' : 'text-ink', d.iso === today ? 'font-semibold ring-1 ring-inset ring-[#1a1a1a]' : '', 'hover:bg-[#f1f1f1]'].join(' ')"
                        x-text="d.day"></button>
            </template>
        </div>

        <div class="mt-2 flex items-center justify-between border-t border-line pt-2">
            @if ($clearable)
                <button type="button" @click="clear()" class="rounded-full px-2.5 py-1 text-sm font-medium text-ink-subdued hover:bg-[#f1f1f1] hover:text-ink">Effacer</button>
            @else
                <span></span>
            @endif
            <button type="button" @click="pickToday()" :disabled="isDisabled(today)" class="rounded-full bg-[#ebebeb] px-3 py-1 text-sm font-semibold text-ink hover:bg-[#e0e0e0] disabled:opacity-40">Aujourd’hui</button>
        </div>
    </div>

    @if ($message)
        <p class="flex items-center gap-1 text-sm text-critical-ink"><flux:icon.exclamation-circle variant="micro" class="size-4" /> {{ $message }}</p>
    @elseif ($help)
        <p class="text-sm text-ink-subdued">{{ $help }}</p>
    @endif
</div>
