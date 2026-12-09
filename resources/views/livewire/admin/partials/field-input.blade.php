{{--
    One input for a champ méta / métaobjet field.
    Vars: $type, $validations (array), $model (wire:model path), $inputId, $label,
          $files (id => name), $metaobjectOptions (definition id => [entry id => name]), $values (Alpine path root for colour).
--}}
@php
    $choices = $type === 'single_line_text' ? ($validations['choices'] ?? []) : [];
    $errorShownByComponent = ! in_array($type, ['boolean', 'file', 'metaobject'], true) && ! $choices;
@endphp

@switch ($type)
    @case ('single_line_text')
        @if ($choices)
            <x-ui.select wire:model="{{ $model }}" :label="$label" label-hidden placeholder="—" :options="['' => '—'] + array_combine($choices, $choices)" />
        @else
            <x-ui.input wire:model="{{ $model }}" id="{{ $inputId }}" maxlength="255" />
        @endif
        @break
    @case ('multi_line_text')
        <x-ui.input wire:model="{{ $model }}" id="{{ $inputId }}" multiline rows="3" maxlength="5000" x-on:keydown.enter.stop />
        @break
    @case ('integer')
        <x-ui.input wire:model="{{ $model }}" id="{{ $inputId }}" type="number" step="1" />
        @break
    @case ('decimal')
        <x-ui.input wire:model="{{ $model }}" id="{{ $inputId }}" inputmode="decimal" />
        @break
    @case ('boolean')
        <x-ui.select wire:model="{{ $model }}" :label="$label" label-hidden placeholder="—" :options="['' => '—', 'true' => 'Vrai', 'false' => 'Faux']" />
        @break
    @case ('date')
        <x-ui.date-picker wire:model="{{ $model }}" id="{{ $inputId }}" />
        @break
    @case ('url')
        <x-ui.input wire:model="{{ $model }}" id="{{ $inputId }}" type="url" placeholder="https://" maxlength="2048" />
        @break
    @case ('color')
        <div class="flex items-center gap-2" x-data>
            <input type="color" class="h-9 w-11 cursor-pointer rounded-[10px] border border-[#d4d4d4] bg-white p-1" aria-label="{{ $label }}"
                   :value="$wire.get(@js($model)) || '#000000'" @input="$wire.set(@js($model), $event.target.value.toUpperCase(), false)">
            <div class="flex-1"><x-ui.input wire:model="{{ $model }}" id="{{ $inputId }}" placeholder="#C0392B" maxlength="7" /></div>
        </div>
        @break
    @case ('file')
        <x-ui.select wire:model="{{ $model }}" :label="$label" label-hidden placeholder="Aucun fichier" :options="['' => 'Aucun fichier'] + $files" />
        @break
    @case ('metaobject')
        @php $entries = $metaobjectOptions[(int) ($validations['metaobject_definition_id'] ?? 0)] ?? []; @endphp
        <x-ui.select wire:model="{{ $model }}" :label="$label" label-hidden placeholder="Aucune entrée" :options="['' => 'Aucune entrée'] + $entries" />
        @if (! $entries)<p class="mt-1 text-xs text-ink-subdued">Aucune entrée pour ce métaobjet.</p>@endif
        @break
@endswitch

@unless ($errorShownByComponent)
    @error($model) <p class="mt-1 text-sm text-critical-ink">{{ $message }}</p> @enderror
@endunless
