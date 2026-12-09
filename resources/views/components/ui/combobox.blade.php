{{--
    Searchable combobox (Shopify-style).
    Single, free text with suggestions:  <x-ui.combobox wire:model="productType" :options="$types" label="Type" />
    Multiple (chips):                    <x-ui.combobox wire:model="tags" :options="$tags" multiple creatable label="Tags" />
    Options: value => label. In single mode the value is the typed text.
--}}
@props([
    'options' => [],
    'label' => null,
    'help' => null,
    'multiple' => false,
    'creatable' => false,
    'placeholder' => 'Rechercher…',
    'max' => 60,
])

@php
    $model = $attributes->whereStartsWith('wire:model')->first();
    $id = 'cbx-'.($model ? str_replace('.', '-', $model) : uniqid());
    $message = $model ? ($errors->first($model) ?: $errors->first($model.'.*')) : null;
    $items = collect($options)->map(fn ($label, $value) => ['value' => (string) $value, 'label' => (string) $label])->values();
@endphp

<div {{ $attributes->only('class')->class('space-y-1') }}
     x-data="{
        value: @js($multiple ? [] : ''),
        items: @js($items),
        multiple: @js((bool) $multiple),
        creatable: @js((bool) $creatable),
        max: @js((int) $max),
        query: '',
        open: false,
        active: 0,
        get values() { return this.multiple ? (this.value || []).map(String) : [String(this.value ?? '')] },
        get term() { return (this.multiple ? this.query : String(this.value ?? '')).trim().toLowerCase() },
        get filtered() {
            const t = this.term;
            const exact = !this.multiple && this.items.some(i => i.label.toLowerCase() === t);
            return this.items.filter(i => exact || !t || i.label.toLowerCase().includes(t)).slice(0, 50);
        },
        get canCreate() {
            const q = this.query.trim();
            return this.multiple && this.creatable && q !== '' && !this.items.some(i => i.label.toLowerCase() === q.toLowerCase());
        },
        labelFor(v) { return (this.items.find(i => i.value === String(v)) || { label: v }).label },
        isSelected(item) { return this.values.includes(item.value) },
        pick(item) {
            if (!this.multiple) { this.value = item.value; this.open = false; return; }
            const vals = this.values.slice();
            const at = vals.indexOf(item.value);
            at >= 0 ? vals.splice(at, 1) : vals.push(item.value);
            this.value = vals;
            this.query = '';
            this.$refs.input.focus();
        },
        create() {
            const q = this.query.trim().slice(0, this.max);
            if (!q) return;
            if (!this.items.some(i => i.value === q)) this.items.unshift({ value: q, label: q });
            if (!this.values.includes(q)) this.value = [...this.values, q];
            this.query = '';
        },
        remove(v) { this.value = this.values.filter(x => x !== String(v)) },
        enter() {
            const list = this.filtered;
            if (this.open && list[this.active] && !(this.canCreate && this.active >= list.length)) return this.pick(list[this.active]);
            if (this.canCreate) return this.create();
            this.open = false;
        },
        move(d) { this.open = true; const n = this.filtered.length + (this.canCreate ? 1 : 0); if (n) this.active = (this.active + d + n) % n },
        backspace() { if (this.multiple && this.query === '' && this.values.length) this.value = this.values.slice(0, -1) },
     }"
     x-modelable="value" {{ $attributes->whereStartsWith('wire:model') }}
     @click.outside="open = false">
    @if ($label)
        <label for="{{ $id }}" class="block text-sm text-ink">{{ $label }}</label>
    @endif

    <div class="relative">
        <div @click="$refs.input.focus(); open = true"
             @class(['field-box flex min-h-9 w-full cursor-text flex-wrap items-center gap-1 px-2.5 py-1', 'border-critical!' => $message])>
            <flux:icon.magnifying-glass variant="micro" class="size-4 shrink-0 text-ink-subdued" />
            @if ($multiple)
                <template x-for="v in values" :key="v">
                    <span class="inline-flex max-w-full items-center gap-1 rounded-md bg-surface-selected py-0.5 pl-1.5 pr-1 text-xs">
                        <span class="truncate" x-text="labelFor(v)"></span>
                        <button type="button" @click.stop="remove(v)" class="rounded text-ink-subdued hover:bg-black/5 hover:text-ink" :aria-label="'Retirer ' + labelFor(v)">
                            <flux:icon.x-mark variant="micro" class="size-3" />
                        </button>
                    </span>
                </template>
                <input x-ref="input" id="{{ $id }}" type="text" x-model="query" maxlength="{{ $max }}" autocomplete="off"
                       :placeholder="values.length ? '' : @js($placeholder)"
                       @focus="open = true" @input="open = true; active = 0"
                       @keydown.enter.prevent="enter()" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)"
                       @keydown.escape="open = false" @keydown.backspace="backspace()" @keydown.tab="open = false"
                       class="min-w-24 flex-1 bg-transparent py-0.5 text-sm text-ink outline-none placeholder:text-ink-disabled"
                       role="combobox" :aria-expanded="open">
            @else
                <input x-ref="input" id="{{ $id }}" type="text" x-model="value" maxlength="{{ $max }}" autocomplete="off" placeholder="{{ $placeholder }}"
                       @focus="open = true" @input="open = true; active = 0"
                       @keydown.enter.prevent="enter()" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)"
                       @keydown.escape="open = false" @keydown.tab="open = false"
                       class="min-w-0 flex-1 bg-transparent py-0.5 text-sm text-ink outline-none placeholder:text-ink-disabled"
                       role="combobox" :aria-expanded="open">
            @endif
        </div>

        <div x-show="open && (filtered.length || canCreate || multiple)" x-cloak
             class="absolute z-30 mt-1 max-h-60 w-full overflow-auto rounded-xl bg-white p-1.5 shadow-popover" role="listbox">
            <template x-for="(item, i) in filtered" :key="item.value">
                <button type="button" @click="pick(item)" @mouseenter="active = i" role="option" :aria-selected="isSelected(item)"
                        :class="active === i ? 'bg-[#f1f1f1]' : ''"
                        class="flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-left text-sm text-ink">
                    @if ($multiple)
                        <span class="flex size-4 shrink-0 items-center justify-center rounded-[5px] border"
                              :class="isSelected(item) ? 'border-[#1a1a1a] bg-[#1a1a1a] text-white' : 'border-[#8a8a8a] bg-white'">
                            <svg x-show="isSelected(item)" class="size-4" viewBox="0 0 16 16" fill="none"><path d="M4 8.5 6.8 11 12 5.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </span>
                    @endif
                    <span class="min-w-0 flex-1 truncate" x-text="item.label"></span>
                    @unless ($multiple)
                        <flux:icon.check variant="micro" class="size-4 text-ink" x-show="isSelected(item)" />
                    @endunless
                </button>
            </template>
            <button type="button" x-show="canCreate" @click="create()" @mouseenter="active = filtered.length"
                    :class="active === filtered.length ? 'bg-surface-hover' : ''"
                    class="flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-left text-sm font-medium text-ink">
                <flux:icon.plus-circle variant="micro" class="size-4" />
                <span class="truncate">Ajouter « <span x-text="query.trim()"></span> »</span>
            </button>
            <p x-show="multiple && !filtered.length && !canCreate" class="px-2 py-1.5 text-sm text-ink-subdued">Aucun résultat</p>
        </div>
    </div>

    @if ($message)
        <p class="text-sm text-critical-ink">{{ $message }}</p>
    @elseif ($help)
        <p class="text-sm text-ink-subdued">{{ $help }}</p>
    @endif
</div>
