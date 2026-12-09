<?php

namespace App\Support;

use App\Models\BlogPost;
use App\Models\Collection;
use App\Models\Media;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * "Fichiers" shows every file of the store (b7al Shopify): uploads from the Files page plus the
 * images of products, collections, blog posts, logo and theme sections. Files on the public disk
 * are mirrored into `media` (sync), and usage is looked up by path.
 */
class MediaLibrary
{
    public const CACHE_KEY = 'media.synced';

    /** Folder on the public disk => source label. */
    public const SOURCES = [
        'products' => 'Produits',
        'collections' => 'Collections',
        'blog' => 'Articles de blog',
        'theme' => 'Boutique en ligne',
        'logos' => 'Logo',
        'files' => 'Téléversés',
        'seo' => 'Images de partage (SEO)',
    ];

    private const MIMES = [
        'webp' => 'image/webp', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
        'gif' => 'image/gif', 'svg' => 'image/svg+xml', 'pdf' => 'application/pdf',
    ];

    /** Mark the library stale (call after any upload). */
    public static function touch(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** Sync at most once a minute unless touched. */
    public static function syncIfStale(): void
    {
        if (Cache::add(self::CACHE_KEY, true, 60)) {
            self::sync();
        }
    }

    /** Add rows for files found on disk, drop rows whose file is gone. Returns [added, removed]. */
    public static function sync(): array
    {
        $disk = Storage::disk('public');

        $onDisk = collect(array_keys(self::SOURCES))
            ->flatMap(fn ($dir) => $disk->allFiles($dir))
            ->filter(fn ($path) => isset(self::MIMES[strtolower(pathinfo($path, PATHINFO_EXTENSION))]))
            ->values();

        $known = Media::query()->pluck('path', 'id');

        $removed = $known->reject(fn ($path) => $onDisk->contains($path))->keys();
        if ($removed->isNotEmpty()) {
            Media::whereIn('id', $removed)->delete();
        }

        $missing = $onDisk->diff($known->values())->values();
        $names = self::usage($missing->all());

        foreach ($missing as $path) {
            $absolute = $disk->path($path);
            $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $size = @getimagesize($absolute) ?: [null, null];
            $use = $names[$path][0] ?? null;

            (new Media)->forceFill([
                'path' => $path,
                'original_name' => mb_substr($use ? $use['name'].'.'.$extension : basename($path), 0, 250),
                'mime' => self::MIMES[$extension],
                'size' => (int) $disk->size($path),
                'width' => $size[0],
                'height' => $size[1],
                'alt' => $use['alt'] ?? null,
                'created_at' => now()->setTimestamp($disk->lastModified($path)),
                'updated_at' => now(),
            ])->save();
        }

        return [$missing->count(), $removed->count()];
    }

    /**
     * Where each path is used.
     *
     * @param  list<string>  $paths
     * @return array<string, list<array{type:string, name:string, url:?string, alt:?string}>>
     */
    public static function usage(array $paths): array
    {
        if ($paths === []) {
            return [];
        }

        $out = [];
        $add = function (string $path, string $type, string $name, ?string $url, ?string $alt = null) use (&$out) {
            $out[$path][] = ['type' => $type, 'name' => $name, 'url' => $url, 'alt' => $alt];
        };

        ProductImage::query()->whereIn('path', $paths)->with('product:id,title')->get(['id', 'product_id', 'path', 'alt'])
            ->each(fn ($image) => $image->product
                ? $add($image->path, 'Produit', $image->product->title, route('admin.products.edit', $image->product_id), $image->alt)
                : $add($image->path, 'Produit', 'Produit supprimé', null));

        Collection::query()->whereIn('image_path', $paths)->get(['id', 'title', 'image_path'])
            ->each(fn ($c) => $add($c->image_path, 'Collection', $c->title, route('admin.collections.edit', $c->id)));

        BlogPost::query()->whereIn('image_path', $paths)->get(['id', 'title', 'image_path'])
            ->each(fn ($p) => $add($p->image_path, 'Article', $p->title, route('admin.blog.edit', $p->id)));

        $logo = Setting::get('store.logo');
        if ($logo && in_array($logo, $paths, true)) {
            $add($logo, 'Boutique', 'Logo', route('admin.theme.edit'));
        }

        $icon = Setting::get('store.icon');
        if ($icon && in_array($icon, $paths, true)) {
            $add($icon, 'Boutique', "Icône de l'administration", route('admin.settings.general'));
        }

        // Image de partage (SEO), uploaded or picked in Fichiers.
        foreach ([
            [Product::class, 'Produit', 'admin.products.edit'],
            [Collection::class, 'Collection', 'admin.collections.edit'],
            [Page::class, 'Page', 'admin.pages.edit'],
            [BlogPost::class, 'Article', 'admin.blog.edit'],
        ] as [$model, $type, $route]) {
            $model::query()->whereIn('seo_image_path', $paths)->get(['id', 'title', 'seo_image_path', 'seo_image_alt'])
                ->each(fn ($item) => $add($item->seo_image_path, $type.' (partage)', $item->title, route($route, $item->id), $item->seo_image_alt));
        }

        foreach ((array) Setting::get('theme.home_sections', []) as $section) {
            $image = $section['settings']['image_path'] ?? null;
            if ($image && in_array($image, $paths, true)) {
                $add($image, 'Boutique', 'Section « '.($section['settings']['heading'] ?? $section['type'] ?? 'accueil').' »', route('admin.theme.edit'));
            }
        }

        return $out;
    }

    public static function sourceOf(string $path): string
    {
        return self::SOURCES[strtok($path, '/')] ?? 'Autre';
    }
}
