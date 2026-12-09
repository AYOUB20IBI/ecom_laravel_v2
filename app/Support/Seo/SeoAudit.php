<?php

namespace App\Support\Seo;

use App\Enums\ProductStatus;
use App\Models\BlogPost;
use App\Models\Collection;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Setting;
use Illuminate\Support\Collection as Items;

/**
 * Audit SEO of the whole store: technical checks (store public, HTTPS, sitemap, Search Console…)
 * and the score of every product, collection, page and blog post (SeoScore), with duplicates.
 */
class SeoAudit
{
    public const TYPES = [
        'products' => 'Produits',
        'collections' => 'Collections',
        'pages' => 'Pages',
        'posts' => 'Articles de blog',
    ];

    /** Items scored per type (the lowest first). */
    private const MAX_ITEMS = 5000;

    /**
     * @return list<array{label: string, status: string, message: string, url: ?string}>
     */
    public static function technical(): array
    {
        $google = Setting::group('google');
        $private = Setting::get('storefront.visibility') === 'private';
        $url = (string) config('app.url');
        $missingAlt = ProductImage::query()->where(fn ($q) => $q->whereNull('alt')->orWhere('alt', ''))
            ->whereHas('product', fn ($q) => $q->where('status', ProductStatus::Active))->count();

        $checks = [
            ['Boutique visible par Google', $private ? 'critical' : 'good', $private ? 'La boutique est privée : Google ne peut rien indexer.' : 'La boutique est publique.', route('admin.theme.index')],
            ['Adresse en HTTPS', str_starts_with($url, 'https://') ? 'good' : 'warning', str_starts_with($url, 'https://') ? $url : "APP_URL ({$url}) n'est pas en HTTPS : Google favorise les sites sécurisés.", null],
            ['Mode débogage', config('app.debug') ? 'warning' : 'good', config('app.debug') ? 'APP_DEBUG est activé : à désactiver en production.' : 'Désactivé.', null],
            ['Sitemap et robots.txt', $private ? 'warning' : 'good', $private ? 'Fermés tant que la boutique est privée.' : route('seo.sitemap'), route('admin.settings.google')],
            ['Google Search Console', $google['site_verified_at'] ? 'good' : ($google['verification'] ? 'warning' : 'critical'),
                $google['site_verified_at'] ? 'Site validé.' : ($google['verification'] ? 'Balise en place, site pas encore validé.' : 'Pas encore relié à Search Console.'), route('admin.settings.google')],
            ['Mesure d\'audience', ($google['ga_id'] || $google['gtm_id']) ? 'good' : 'warning', ($google['ga_id'] || $google['gtm_id']) ? 'Google Analytics / Tag Manager installé.' : 'Aucun outil de mesure (Google Analytics).', route('admin.settings.google')],
            ['llms.txt (assistants IA)', $google['llms_enabled'] ? 'good' : 'warning', $google['llms_enabled'] ? 'Publié.' : 'Désactivé : les assistants IA connaissent moins bien la boutique.', route('admin.settings.google')],
            ['Logo de la boutique', Setting::get('store.logo') ? 'good' : 'warning', Setting::get('store.logo') ? 'Présent (utilisé par Google pour la marque).' : 'Ajoutez un logo : Google l\'affiche à côté de la marque.', route('admin.settings.general')],
            ['Texte alternatif des images produits', $missingAlt === 0 ? 'good' : 'warning', $missingAlt === 0 ? 'Toutes les images des produits actifs ont un texte alternatif.' : "{$missingAlt} image(s) de produits actifs sans texte alternatif.", route('admin.products.index')],
        ];

        return array_map(fn ($c) => ['label' => $c[0], 'status' => $c[1], 'message' => $c[2], 'url' => $c[3]], $checks);
    }

    /**
     * Scored items of a type, lowest score first.
     *
     * @return Items<int, array{id: int, title: string, url: string, published: bool, score: int, issues: list<string>}>
     */
    public static function items(string $type): Items
    {
        $rows = match ($type) {
            'products' => Product::query()->withExists('images')->limit(self::MAX_ITEMS)
                ->get(['id', 'title', 'slug', 'description', 'status', 'seo_title', 'seo_description', 'seo_image_path'])
                ->map(fn (Product $p) => [$p, $p->description, $p->images_exists || $p->seo_image_path, $p->status === ProductStatus::Active, route('admin.products.edit', $p->id)]),
            'collections' => Collection::query()->withExists(['products as has_product_image' => fn ($q) => $q->whereHas('images')])->limit(self::MAX_ITEMS)
                ->get(['id', 'title', 'slug', 'description', 'is_published', 'image_path', 'seo_title', 'seo_description', 'seo_image_path'])
                ->map(fn (Collection $c) => [$c, $c->description, $c->seo_image_path || $c->image_path || $c->has_product_image, $c->is_published, route('admin.collections.edit', $c->id)]),
            'pages' => Page::query()->limit(self::MAX_ITEMS)
                ->get(['id', 'title', 'slug', 'body', 'is_published', 'seo_title', 'seo_description', 'seo_image_path'])
                ->map(fn (Page $p) => [$p, $p->body, $p->seo_image_path || SeoImage::automatic($p), $p->is_published, route('admin.pages.edit', $p->id)]),
            'posts' => BlogPost::query()->limit(self::MAX_ITEMS)
                ->get(['id', 'title', 'slug', 'excerpt', 'body', 'status', 'image_path', 'seo_title', 'seo_description', 'seo_image_path'])
                ->map(fn (BlogPost $p) => [$p, $p->excerpt.' '.$p->body, $p->seo_image_path || SeoImage::automatic($p), $p->status === 'published', route('admin.blog.edit', $p->id)]),
            default => collect(),
        };

        $seoTitle = fn ($model) => mb_strtolower(trim((string) ($model->seo_title ?: $model->title)));
        $duplicates = $rows->countBy(fn ($row) => $seoTitle($row[0]))->filter(fn ($n) => $n > 1);

        return $rows->map(function ($row) use ($duplicates, $seoTitle) {
            [$model, $content, $hasImage, $published, $url] = $row;
            $result = SeoScore::analyze([
                'title' => $model->title, 'seo_title' => $model->seo_title, 'seo_description' => $model->seo_description,
                'content' => (string) $content, 'slug' => $model->slug, 'has_image' => (bool) $hasImage,
            ]);
            $issues = collect($result['checks'])->where('status', '!=', 'good')->sortBy('points')->pluck('message')->values()->all();
            if (isset($duplicates[$seoTitle($model)])) {
                array_unshift($issues, 'Même titre SEO que '.($duplicates[$seoTitle($model)] - 1).' autre(s) page(s) : rendez-le unique.');
            }

            return ['id' => $model->id, 'title' => (string) $model->title, 'url' => $url, 'published' => (bool) $published, 'score' => $result['score'], 'issues' => $issues];
        })->sortBy([['score', 'asc'], ['title', 'asc']])->values();
    }

    /** Average score of scored items (null when there are none). */
    public static function average(Items $items): ?int
    {
        return $items->isEmpty() ? null : (int) round($items->avg('score'));
    }
}
