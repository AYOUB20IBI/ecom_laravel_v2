{{-- One editable cell of the bulk editor. $model = "variants.v12.price", $key = column. --}}
@php $invalid = $errors->has($model); @endphp
@if (in_array($key, ['track_inventory', 'continue_selling'], true))
    <label class="flex justify-center py-1.5"><input type="checkbox" wire:model="{{ $model }}" aria-label="{{ $label }}" class="size-4 cursor-pointer accent-[#303030]"></label>
@elseif ($key === 'status')
    <x-ui.select wire:model="{{ $model }}" :options="$statusOptions" :label="$label" label-hidden :error="$invalid ? ' ' : null" />
@else
    <input type="text" wire:model="{{ $model }}" data-col="{{ $key }}" aria-label="{{ $label }}"
           @if (in_array($key, ['price', 'compare_at_price', 'cost', 'stock', 'weight_grams', 'position'], true)) inputmode="decimal" @endif
           maxlength="{{ $key === 'tags' ? 500 : ($key === 'title' ? 190 : 120) }}"
           @class([
               'h-8 w-full rounded-md border bg-transparent px-2 text-sm outline-none focus:border-ink focus:bg-white focus:shadow-[0_0_0_2px_rgba(0,0,0,0.08)]',
               'text-right tabular-nums' => in_array($key, ['price', 'compare_at_price', 'cost', 'stock', 'weight_grams', 'position'], true),
               'border-critical-ink bg-critical-bg' => $invalid,
               'border-transparent hover:border-line' => ! $invalid,
           ])>
@endif
