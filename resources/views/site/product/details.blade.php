{{-- Fiche produit · Livraison et paiement (accordéon). Inside x-data="productPage(...)"; vars: $product, $images, $first, $initialId, $similar. --}}
<div class="mt-8 divide-y divide-black/[.06] border-y border-black/[.06] text-sm">
    <details class="group py-4">
        <summary class="flex cursor-pointer list-none items-center justify-between font-medium">Livraison <flux:icon.plus variant="micro" class="size-4 group-open:rotate-45 transition" /></summary>
        <p class="mt-3 text-black/65">Livraison partout au Maroc. Les frais sont calculés au moment de la commande.</p>
    </details>
    <details class="group py-4">
        <summary class="flex cursor-pointer list-none items-center justify-between font-medium">Paiement <flux:icon.plus variant="micro" class="size-4 group-open:rotate-45 transition" /></summary>
        <p class="mt-3 text-black/65">Paiement à la livraison.</p>
    </details>
</div>
