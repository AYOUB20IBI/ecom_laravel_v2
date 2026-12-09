{{-- Page collection · Filtres, tri, grille des produits et pagination. Vars: $collection, $products, $filters, $sort, $types. --}}
<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6" x-data="{ filters: false }">
    <form method="GET" class="mb-8 flex flex-wrap items-center gap-3 border-y border-black/[.06] py-3 text-sm" x-ref="form">
        <button type="button" @click="filters = !filters" class="inline-flex items-center gap-2 rounded-full border border-black/15 px-4 py-2 hover:border-black/40">
            <flux:icon.adjustments-horizontal variant="micro" class="size-4" /> Filtrer
            @php $active = collect($filters)->except(['sort', 'page'])->filter()->count(); @endphp
            @if ($active)<span class="rounded-full bg-[var(--store-primary)] px-1.5 text-[11px] font-bold text-white">{{ $active }}</span>@endif
        </button>
        <span class="text-black/50">{{ $products->total() }} produit(s)</span>
        <label class="ml-auto flex items-center gap-2">
            <span class="text-black/50">Trier par</span>
            <select name="sort" @change="$refs.form.submit()" class="rounded-full border border-black/15 bg-transparent px-3 py-2 pr-8 outline-none">
                @foreach (\App\Http\Controllers\Site\CollectionController::SORTS as $value => $label)
                    <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>

        <div x-show="filters" x-cloak x-transition class="grid w-full gap-4 rounded-[var(--store-radius)] bg-black/[.03] p-5 sm:grid-cols-4">
            <label class="flex items-center gap-2">
                <input type="checkbox" name="dispo" value="1" @checked(isset($filters['dispo'])) class="size-4 accent-[var(--store-primary)]"> En stock uniquement
            </label>
            @if ($types->count() > 1)
                <label class="flex flex-col gap-1">
                    <span class="text-xs text-black/50">Type</span>
                    <select name="type" class="rounded-lg border border-black/15 bg-white px-3 py-2">
                        <option value="">Tous</option>
                        @foreach ($types as $type)<option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ $type }}</option>@endforeach
                    </select>
                </label>
            @endif
            <div class="flex items-end gap-2">
                <label class="flex flex-1 flex-col gap-1"><span class="text-xs text-black/50">Prix min</span>
                    <input type="number" name="min" min="0" value="{{ $filters['min'] ?? '' }}" class="rounded-lg border border-black/15 bg-white px-3 py-2"></label>
                <label class="flex flex-1 flex-col gap-1"><span class="text-xs text-black/50">Prix max</span>
                    <input type="number" name="max" min="0" value="{{ $filters['max'] ?? '' }}" class="rounded-lg border border-black/15 bg-white px-3 py-2"></label>
            </div>
            <div class="flex items-end gap-3">
                <button class="rounded-full bg-[var(--store-primary)] px-5 py-2 font-semibold text-white">Appliquer</button>
                <a href="{{ route('collections.show', $collection->slug) }}" class="underline underline-offset-4">Effacer</a>
            </div>
        </div>
    </form>

    @if ($products->isEmpty())
        <div class="py-24 text-center">
            <p class="text-lg">Aucun produit ne correspond à votre recherche.</p>
            <a href="{{ route('collections.show', $collection->slug) }}" class="mt-4 inline-block underline underline-offset-4">Effacer les filtres</a>
        </div>
    @else
        <div class="grid grid-cols-2 gap-x-4 gap-y-10 md:grid-cols-3 md:gap-x-6 lg:grid-cols-4">
            @foreach ($products as $product)
                <x-site.product-card :product="$product" />
            @endforeach
        </div>
        <x-site.pagination :paginator="$products" />
    @endif
</div>
