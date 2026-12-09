<?php

namespace App\Support\Seo;

use App\Models\BlogPost;
use App\Models\Collection;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Image de partage (og:image) of a product, collection, page or blog post: the one chosen
 * (uploaded or picked in Fichiers), else an automatic one (product picture, collection image,
 * article image, first picture of the content).
 */
class SeoImage
{
    /** Folder of the images uploaded for SEO. Only these are deleted when replaced. */
    public const DIRECTORY = 'seo';

    /** @return array{url: string, alt: string, auto: bool}|null */
    public static function for(Model $model): ?array
    {
        if ($model->seo_image_path) {
            return ['url' => Storage::disk('public')->url($model->seo_image_path), 'alt' => (string) ($model->seo_image_alt ?: $model->title), 'auto' => false];
        }

        $auto = self::automatic($model);

        return $auto ? [...$auto, 'auto' => true] : null;
    }

    public static function url(Model $model): ?string
    {
        return self::for($model)['url'] ?? null;
    }

    /** @return array{url: string, alt: string}|null */
    public static function automatic(Model $model): ?array
    {
        $title = (string) $model->title;

        return match (true) {
            $model instanceof Product => self::productImage($model),
            $model instanceof Collection => $model->image_path
                ? ['url' => Storage::disk('public')->url($model->image_path), 'alt' => $title]
                : self::firstProductImage($model),
            $model instanceof BlogPost => $model->image_path
                ? ['url' => Storage::disk('public')->url($model->image_path), 'alt' => $title]
                : self::firstImageIn((string) $model->body, $title),
            $model instanceof Page => self::firstImageIn((string) $model->body, $title),
            default => null,
        };
    }

    /** What « Automatique » uses, said to the admin. */
    public static function automaticLabel(string $type): string
    {
        return match ($type) {
            'product' => 'la première image du produit',
            'collection' => 'l\'image de la collection, sinon celle de son premier produit',
            'post' => 'l\'image de l\'article, sinon la première image du texte',
            default => 'la première image du contenu',
        };
    }

    public static function isOwnUpload(?string $path): bool
    {
        return $path !== null && str_starts_with($path, self::DIRECTORY.'/');
    }

    private static function productImage(Product $product): ?array
    {
        $image = $product->relationLoaded('images')
            ? $product->images->sortBy('position')->first()
            : $product->images()->orderBy('position')->first();

        return $image ? ['url' => $image->url(), 'alt' => (string) ($image->alt ?: $product->title)] : null;
    }

    private static function firstProductImage(Collection $collection): ?array
    {
        if (! $collection->exists) {
            return null;
        }
        $image = ProductImage::query()
            ->whereIn('product_id', $collection->products()->select('products.id'))
            ->orderBy('position')->orderBy('id')->first();

        return $image ? ['url' => $image->url(), 'alt' => (string) ($image->alt ?: $collection->title)] : null;
    }

    private static function firstImageIn(string $html, string $title): ?array
    {
        if (! preg_match('/<img\b[^>]*\bsrc\s*=\s*["\']([^"\']+)["\'][^>]*>/i', $html, $m)) {
            return null;
        }
        $src = html_entity_decode($m[1], ENT_QUOTES);
        if (! preg_match('#^(https?://|/)#i', $src)) {
            return null;
        }
        $alt = preg_match('/<img\b[^>]*\balt\s*=\s*["\']([^"\']*)["\']/i', $m[0], $a) ? trim($a[1]) : '';

        return ['url' => $src, 'alt' => $alt !== '' ? $alt : $title];
    }
}
