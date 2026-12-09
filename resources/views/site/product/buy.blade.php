{{-- Fiche produit · Options, quantité et « Ajouter au panier ». Inside x-data="productPage(...)"; vars: $product, $images, $first, $initialId, $similar. --}}
<form method="POST" action="{{ Route::has('cart.add') ? route('cart.add') : '#' }}" class="mt-8 space-y-6">
    @csrf
    <input type="hidden" name="variant_id" :value="variant?.id" value="{{ $initialId }}">

    @foreach ($product->options as $o => $option)
        <fieldset>
            <legend class="mb-2 text-sm">{{ $option->name }} : <span class="font-semibold" x-text="selected[{{ $o }}]"></span></legend>
            <div class="flex flex-wrap gap-2">
                @foreach ($option->values as $value)
                    <button type="button" @click="choose({{ $o }}, @js($value))"
                            class="min-w-12 rounded-full border px-4 py-2 text-sm transition"
                            :class="{
                                'border-black bg-black text-white': selected[{{ $o }}] === @js($value),
                                'border-black/15 hover:border-black/50': selected[{{ $o }}] !== @js($value),
                                'line-through opacity-50': !isPossible({{ $o }}, @js($value)),
                            }">{{ $value }}</button>
                @endforeach
            </div>
        </fieldset>
    @endforeach

    <div class="flex flex-wrap items-stretch gap-3">
        <div class="flex items-center rounded-full border border-black/15">
            <button type="button" @click="qty = Math.max(1, qty - 1)" class="px-4 py-3" aria-label="Diminuer la quantité"><flux:icon.minus variant="micro" class="size-4" /></button>
            <input type="number" name="quantity" x-model.number="qty" min="1" max="99" class="w-10 bg-transparent text-center outline-none [appearance:textfield]" aria-label="Quantité">
            <button type="button" @click="qty = Math.min(99, qty + 1)" class="px-4 py-3" aria-label="Augmenter la quantité"><flux:icon.plus variant="micro" class="size-4" /></button>
        </div>
        @if (Route::has('cart.add'))
            <button type="submit" :disabled="!variant || !variant.available"
                    class="flex-1 rounded-full bg-[var(--store-primary)] px-8 py-3.5 text-sm font-semibold text-white transition hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-40">
                <span x-text="!variant ? 'Indisponible' : (variant.available ? 'Ajouter au panier' : 'Épuisé')">Ajouter au panier</span>
            </button>
        @else
            <span class="flex flex-1 items-center justify-center rounded-full bg-black/5 px-8 py-3.5 text-sm text-black/50">Panier bientôt disponible</span>
        @endif
    </div>

    <p class="flex items-center gap-2 text-sm" x-show="variant" x-cloak>
        <span class="size-2 rounded-full" :class="variant?.available ? 'bg-emerald-500' : 'bg-red-500'"></span>
        <span x-text="!variant?.available ? 'Épuisé' : (variant.stock !== null && variant.stock <= 5 ? 'Plus que ' + variant.stock + ' en stock' : 'En stock')"></span>
    </p>
</form>
