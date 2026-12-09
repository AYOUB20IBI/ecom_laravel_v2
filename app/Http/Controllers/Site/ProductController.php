<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Support\LayoutTemplate;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function show(Request $request, string $slug): View
    {
        $product = Product::query()->active()->where('slug', $slug)
            ->with(['images', 'options', 'variants', 'collections:id'])
            ->firstOrFail();

        abort_if($product->variants->isEmpty(), 404);

        $imageIndex = $product->images->values()->mapWithKeys(fn (ProductImage $image, int $i) => [$image->id => $i]);

        $variants = $product->variants->map(fn (ProductVariant $v) => [
            'id' => $v->id,
            'options' => array_values(array_filter([$v->option1, $v->option2, $v->option3], fn ($o) => $o !== null)),
            'title' => $v->title(),
            'price' => Money::format($v->price),
            'compare' => $v->compare_at_price && $v->compare_at_price > $v->price ? Money::format($v->compare_at_price) : null,
            'available' => $v->isAvailable(),
            'stock' => $v->track_inventory && ! $v->continue_selling ? max(0, $v->stock) : null,
            'sku' => $v->sku,
            'image' => $v->image_id !== null ? ($imageIndex[$v->image_id] ?? null) : null,
        ])->values();

        // ?variante=ID (Google Shopping links each variant to its own price and stock).
        $requested = $product->variants->firstWhere('id', (int) $request->query('variante'));
        $initial = $requested ?? $product->variants->first(fn (ProductVariant $v) => $v->isAvailable()) ?? $product->variants->first();

        $collectionIds = $product->collections->pluck('id');
        $similar = Product::query()->active()->forCard()
            ->whereKeyNot($product->id)
            ->where(fn ($q) => $q
                ->whereHas('collections', fn ($c) => $c->whereIn('collections.id', $collectionIds))
                ->when($product->product_type, fn ($q) => $q->orWhere('product_type', $product->product_type)))
            ->inRandomOrder()->limit(4)->get();

        return view('site.product', [
            'product' => $product,
            'variants' => $variants,
            'initialId' => $initial->id,
            'similar' => $similar,
            'layout' => LayoutTemplate::for($product),
        ]);
    }
}
