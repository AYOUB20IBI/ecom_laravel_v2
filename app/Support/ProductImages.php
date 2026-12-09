<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ProductImage;

/**
 * Images of an imported product.
 * - « images »: links downloaded and stored like an upload (WebP) — only for a product without
 *   uploaded images yet, so importing the same file twice does not duplicate them;
 * - « images externes »: https links kept as links (not downloaded), added when not there yet.
 */
class ProductImages
{
    public const MAX_PER_PRODUCT = 10;

    /**
     * @param  list<string>  $download
     * @param  list<string>  $external
     * @return array<string, int> link => product_images id (to give a variant its picture)
     */
    public static function attach(Product $product, array $download, array $external): array
    {
        $ids = $product->images()->whereNotNull('external_url')->pluck('id', 'external_url')->all();
        $position = (int) $product->images()->max('position') + ($product->images()->exists() ? 1 : 0);
        $count = $product->images()->count();

        if (! $product->images()->whereNotNull('path')->exists()) {
            foreach (array_unique($download) as $url) {
                if ($count >= self::MAX_PER_PRODUCT || isset($ids[$url])) {
                    break;
                }
                if ($stored = RemoteImage::store($url, 'products')) {
                    $ids[$url] = $product->images()->create(['path' => $stored['path'], 'alt' => $product->title, 'position' => $position++])->id;
                    $count++;
                }
            }
        }

        foreach (array_unique($external) as $url) {
            $url = ProductImage::externalUrl($url);
            if (! $url || isset($ids[$url]) || $count >= self::MAX_PER_PRODUCT) {
                continue;
            }
            $ids[$url] = $product->images()->create(['external_url' => $url, 'alt' => $product->title, 'position' => $position++])->id;
            $count++;
        }

        return $ids;
    }

    /** « a.jpg, b.jpg » or one per line. */
    public static function split(string $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\s,]*[\r\n]+[\s,]*|,\s*(?=https?:)/i', trim($value)) ?: [])));
    }
}
