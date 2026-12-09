<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Collection;
use App\Models\Page;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Contracts\View\View;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        // Page d'accueil = une page (Boutique en ligne › Page d'accueil), b7al WordPress.
        if ($page = Page::home()) {
            return view('site.page', ['page' => $page, 'isHome' => true]);
        }

        $sections = collect(Setting::get('theme.home_sections', []))->where('enabled', true)->values();

        // Load everything the sections need in a few queries.
        $collectionIds = $sections->flatMap(fn ($s) => array_filter([
            $s['settings']['collection_id'] ?? null,
            ...($s['settings']['collection_ids'] ?? []),
        ]))->unique()->values();

        $collections = $collectionIds->isEmpty() ? collect() : Collection::query()
            ->whereIn('id', $collectionIds)->where('is_published', true)
            ->withCount(['products' => fn ($q) => $q->active()])
            ->get()->keyBy('id');

        $products = [];
        foreach ($sections->where('type', 'featured_collection') as $section) {
            $collectionId = $section['settings']['collection_id'] ?? null;
            $limit = in_array((int) ($section['settings']['limit'] ?? 8), [4, 8, 12], true) ? (int) $section['settings']['limit'] : 8;

            $query = Product::query()->active()->forCard()->limit($limit);
            if ($collectionId && isset($collections[$collectionId])) {
                $query->join('collection_product', 'collection_product.product_id', '=', 'products.id')
                    ->where('collection_product.collection_id', $collectionId)
                    ->orderBy('collection_product.position')->byPosition();
            } else {
                $query->byPosition();
            }
            $products[$section['id']] = $query->get();
        }

        return view('site.home', compact('sections', 'collections', 'products'));
    }
}
