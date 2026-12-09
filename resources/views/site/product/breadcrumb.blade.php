{{-- Fiche produit · Fil d'Ariane. Inside x-data="productPage(...)"; vars: $product, $images, $first, $initialId, $similar. --}}
<nav class="mb-6 text-xs text-black/50" aria-label="Fil d'Ariane">
    <a href="{{ route('home') }}" class="hover:underline">Accueil</a> <span class="mx-1">/</span> <span>{{ $product->title }}</span>
</nav>
