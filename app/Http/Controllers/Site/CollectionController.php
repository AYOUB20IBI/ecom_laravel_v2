<?php

namespace App\Http\Controllers\Site;

use App\Enums\CollectionSort;
use App\Http\Controllers\Controller;
use App\Models\Collection;
use App\Models\Product;
use App\Support\LayoutTemplate;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class CollectionController extends Controller
{
    public const SORTS = [
        'manual' => 'En vedette',
        'best_selling' => 'Meilleures ventes',
        'newest' => 'Nouveautés',
        'price_asc' => 'Prix croissant',
        'price_desc' => 'Prix décroissant',
        'title' => 'Alphabétique, A-Z',
    ];

    public function show(Request $request, string $slug): View
    {
        $data = $request->validate([
            'sort' => ['nullable', 'in:'.implode(',', array_keys(self::SORTS))],
            'dispo' => ['nullable', 'in:1'],
            'type' => ['nullable', 'string', 'max:120'],
            'min' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'max' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        $collection = $slug === 'all'
            ? new Collection(['title' => 'Tous les produits', 'slug' => 'all', 'sort_order' => CollectionSort::Position])
            : Collection::query()->where('slug', $slug)->where('is_published', true)->firstOrFail();

        $sort = $data['sort'] ?? $collection->sort_order->value;
        // « En vedette »: the collection's own order when it is manual, else the products' positions.
        $byCollection = $collection->exists && $collection->sort_order === CollectionSort::Manual;
        if ($sort === CollectionSort::Position->value) {
            $sort = 'manual';
        }

        $query = Product::query()->active()->forCard()
            ->when($collection->exists, fn (Builder $q) => $q
                ->join('collection_product', 'collection_product.product_id', '=', 'products.id')
                ->where('collection_product.collection_id', $collection->id))
            ->when(isset($data['dispo']), fn (Builder $q) => $q->whereHas('variants', fn ($v) => $v
                ->where(fn ($w) => $w->where('track_inventory', false)->orWhere('continue_selling', true)->orWhere('stock', '>', 0))))
            ->when(! empty($data['type']), fn (Builder $q) => $q->where('products.product_type', $data['type']))
            ->when(isset($data['min']), fn (Builder $q) => $q->whereHas('variants', fn ($v) => $v->where('price', '>=', Money::toDecimal($data['min'] * 100))))
            ->when(isset($data['max']), fn (Builder $q) => $q->whereHas('variants', fn ($v) => $v->where('price', '<=', Money::toDecimal($data['max'] * 100))));

        match ($sort) {
            'price_asc' => $query->orderBy('min_price'),
            'price_desc' => $query->orderByDesc('min_price'),
            'title' => $query->orderBy('products.title'),
            'newest', 'best_selling' => $query->latest('products.id'), // best sellers need orders (phase 4)
            default => $byCollection ? $query->orderBy('collection_product.position')->byPosition() : $query->byPosition(),
        };

        $products = $query->paginate(24)->withQueryString();

        $types = Product::query()->active()
            ->when($collection->exists, fn ($q) => $q->whereHas('collections', fn ($c) => $c->whereKey($collection->id)))
            ->whereNotNull('product_type')->distinct()->orderBy('product_type')->pluck('product_type');

        return view('site.collection', [
            'collection' => $collection,
            'products' => $products,
            'types' => $types,
            'sort' => $sort,
            'filters' => $data,
            'layout' => $collection->exists ? LayoutTemplate::for($collection) : null,
        ]);
    }
}
