{{--
    Date filter: presets as rows + custom « Du / Au » range (Shopify-style).
    <x-admin.date-range :options="[...]" :period="$period" :from="$from" :to="$to" :label="$rangeLabel" />
    The Livewire component uses App\Livewire\Concerns\WithDateRange (applyRange, period).
--}}
@props(['options' => [], 'period' => '', 'from' => '', 'to' => '', 'label' => null])

@php
    $current = $period === 'custom' && $label ? $label : ($options[$period] ?? reset($options));
@endphp

<div {{ $attributes->class('relative') }}
     x-data="{ open: false }"
     @click.outside="open = false" @keydown.escape="open = false">
    <button type="button" @click="open = !open" :aria-expanded="open"
            class="inline-flex h-8 items-center gap-2 rounded-full bg-[#ebebeb] px-3 text-sm font-medium text-ink hover:bg-[#e0e0e0]">
        <flux:icon.calendar variant="micro" class="size-4 text-ink" />
        <span>{{ $current }}</span>
        <flux:icon.chevron-down variant="micro" class="size-4 text-ink-subdued" />
    </button>

    <div x-show="open" x-cloak class="absolute left-0 z-40 mt-1 w-80 max-w-[calc(100vw-2rem)] rounded-2xl bg-white p-1.5 shadow-popover">
        <ul role="listbox" aria-label="Période">
            @foreach ($options as $key => $text)
                <li>
                    <button type="button" role="option" aria-selected="{{ (string) $period === (string) $key ? 'true' : 'false' }}"
                            wire:click="$set('period', '{{ $key }}')" @click="open = false"
                            class="flex w-full items-center justify-between rounded-lg px-2 py-1.5 text-left text-sm hover:bg-surface-hover">
                        <span @class(['font-semibold' => (string) $period === (string) $key])>{{ $text }}</span>
                        @if ((string) $period === (string) $key)<flux:icon.check variant="micro" class="size-4" />@endif
                    </button>
                </li>
            @endforeach
        </ul>

        <form class="mt-1.5 border-t border-line px-1.5 pb-1 pt-2.5"
              x-data="dateRange({ from: @js($from ?: ''), to: @js($to ?: ''), max: @js(now()->format('Y-m-d')) })"
              @submit.prevent="if (ready()) { $wire.applyRange(from, to || from); open = false }">
            <p class="px-1 text-xs font-semibold text-ink-subdued">Période personnalisée</p>
            <div class="mt-2 grid grid-cols-2 gap-2">
                <div class="rounded-[10px] border px-2.5 py-1.5" :class="!to && from ? 'border-[#d4d4d4]' : 'border-[#1a1a1a]'">
                    <span class="block text-[11px] text-ink-subdued">Du</span>
                    <span class="block text-sm font-medium" :class="from ? 'text-ink' : 'text-ink-disabled'" x-text="format(from) || '—'"></span>
                </div>
                <div class="rounded-[10px] border px-2.5 py-1.5" :class="from && !to ? 'border-[#1a1a1a]' : 'border-[#d4d4d4]'">
                    <span class="block text-[11px] text-ink-subdued">Au</span>
                    <span class="block text-sm font-medium" :class="to ? 'text-ink' : 'text-ink-disabled'" x-text="format(to) || '—'"></span>
                </div>
            </div>

            <div class="mt-2 flex items-center justify-between">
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

            <div class="mt-1 grid grid-cols-7 text-center" @mouseleave="hover = ''">
                <template x-for="(w, i) in weekdays" :key="i">
                    <span class="pb-1 text-xs font-medium text-ink-subdued" x-text="w"></span>
                </template>
                <template x-for="d in days()" :key="d.iso">
                    <div class="my-0.5" :class="inRange(d.iso) ? 'bg-[#f1f1f1]' : (d.iso === from && end() && end() !== from ? 'rounded-l-full bg-[#f1f1f1]' : (d.iso === end() && from && end() !== from ? 'rounded-r-full bg-[#f1f1f1]' : ''))">
                        <button type="button" @click="pick(d.iso)" @mouseenter="hover = d.iso" :disabled="isDisabled(d.iso)" :aria-label="format(d.iso)"
                                class="mx-auto flex size-8 items-center justify-center rounded-full text-sm tabular-nums disabled:cursor-not-allowed disabled:opacity-30"
                                :class="isEdge(d.iso)
                                    ? 'bg-[#1a1a1a] font-semibold text-white'
                                    : [d.outside ? 'text-ink-disabled' : 'text-ink', d.iso === today ? 'font-semibold ring-1 ring-inset ring-[#1a1a1a]' : '', 'hover:bg-[#e3e3e3]'].join(' ')"
                                x-text="d.day"></button>
                    </div>
                </template>
            </div>

            <div class="mt-2 flex items-center justify-end gap-2 border-t border-line pt-2">
                <button type="button" @click="open = false" class="h-8 rounded-full border border-[#d4d4d4] bg-white px-3 text-sm font-semibold text-ink hover:bg-surface-hover">Annuler</button>
                <button type="submit" :disabled="!ready()" class="h-8 rounded-full bg-[#1a1a1a] px-3 text-sm font-semibold text-white hover:bg-black disabled:opacity-40">Appliquer</button>
            </div>
        </form>
    </div>

    @error('range')<p class="mt-1 text-xs text-critical-ink">{{ $message }}</p>@enderror
</div>
