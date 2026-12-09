{{-- Fiche produit · Prix (suit la variante choisie). Inside x-data="productPage(...)"; vars: $product, $images, $first, $initialId, $similar. --}}
<div class="mt-4 flex items-baseline gap-3 text-xl">
    <span class="font-semibold" :class="variant?.compare && 'text-[var(--store-accent)]'" x-text="variant?.price">{{ \App\Support\Money::format($first->price) }}</span>
    <s class="text-base text-black/45" x-show="variant?.compare" x-text="variant?.compare" x-cloak></s>
</div>
<p class="mt-1 text-xs text-black/50">Taxes incluses.</p>
