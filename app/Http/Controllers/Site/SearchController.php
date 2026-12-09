<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\Product;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SearchController extends Controller
{
    public function __invoke(Request $request): View
    {
        $q = Str::limit(trim((string) $request->query('q', '')), 100, '');
        $products = null;
        $pages = collect();

        if (mb_strlen($q) >= 2) {
            $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';

            $products = Product::query()->active()->forCard()
                ->where(fn ($w) => $w->where('products.title', 'like', $term)
                    ->orWhere('products.vendor', 'like', $term)
                    ->orWhere('products.product_type', 'like', $term)
                    ->orWhere('products.tags', 'like', $term)
                    ->orWhereHas('variants', fn ($v) => $v->where('sku', $q)))
                ->orderByRaw('products.title like ? desc', [$q.'%'])
                ->latest('products.id')
                ->paginate(24)->withQueryString();

            $pages = Page::query()->where('is_published', true)->where('title', 'like', $term)->limit(5)->get(['id', 'title', 'slug']);
        }

        return view('site.search', compact('q', 'products', 'pages'));
    }
}
