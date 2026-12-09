{{-- Fiche produit · « Vous aimerez aussi ». Inside x-data="productPage(...)"; vars: $product, $images, $first, $initialId, $similar. --}}
@if ($similar->isNotEmpty())
    <section class="mt-24">
        <h2 class="mb-8 text-2xl font-bold tracking-tight">Vous aimerez aussi</h2>
        <div class="grid grid-cols-2 gap-x-4 gap-y-10 md:grid-cols-4 md:gap-x-6">
            @foreach ($similar as $item)<x-site.product-card :product="$item" />@endforeach
        </div>
    </section>
@endif
