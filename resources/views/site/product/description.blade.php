{{-- Fiche produit · Description. Inside x-data="productPage(...)"; vars: $product, $images, $first, $initialId, $similar. --}}
@if ($product->description)
    <div class="prose-store mt-10 border-t border-black/[.06] pt-8 text-[15px] leading-relaxed text-black/75">{!! $product->description !!}</div>
@endif
