{{-- Page collection · Fil d'Ariane. Vars: $collection, $products, $filters, $sort, $types. --}}
<nav class="mb-4 text-xs text-black/50" aria-label="Fil d'Ariane">
    <a href="{{ route('home') }}" class="hover:underline">Accueil</a> <span class="mx-1">/</span> <span>{{ $collection->title }}</span>
</nav>
