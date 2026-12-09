<?php

namespace App\Support;

use App\Models\BlogPost;
use App\Models\Collection;
use App\Models\Menu;
use App\Models\OrderItem;
use App\Models\Page;
use App\Models\PageTemplate;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

/**
 * Widgets dynamiques du constructeur (b7al Elementor): the editor saves an empty
 * `<div data-ce-widget="type" data-ce-…>` and the server renders the live content.
 * Every parameter is whitelisted and bounded here; nothing is trusted from the HTML.
 */
class BuilderWidgets
{
    public const TYPES = [
        'products', 'product', 'collections', 'posts', 'menu', 'logo', 'icons',
        'search', 'store', 'copyright', 'announcement', 'newsletter', 'loop', 'megamenu',
    ];

    /** data-ce-* attributes the sanitizer keeps on <div>. */
    public const ATTRIBUTES = [
        'data-ce-widget', 'data-ce-source', 'data-ce-collection', 'data-ce-limit', 'data-ce-columns',
        'data-ce-product', 'data-ce-handle', 'data-ce-layout', 'data-ce-field', 'data-ce-heading', 'data-ce-text',
        'data-ce-align', 'data-ce-video-url', 'data-ce-map-address',
        // Grille / Carrousel de boucle
        'data-ce-template', 'data-ce-query', 'data-ce-sort', 'data-ce-offset', 'data-ce-columns-tablet', 'data-ce-columns-mobile',
        'data-ce-gap', 'data-ce-pagination', 'data-ce-arrows', 'data-ce-dots', 'data-ce-autoplay', 'data-ce-interval', 'data-ce-empty',
        // En-tête: comportement (collant, transparent, barre du haut masquée au défilement)
        'data-ce-sticky', 'data-ce-transparent', 'data-ce-topbar-hide',
    ];

    /** data-ce-* attributes kept on <img>: dynamic source and link on click. */
    public const IMAGE_ATTRIBUTES = ['data-ce-image', 'data-ce-link', 'data-ce-link-blank'];

    public const SOURCES = ['collection' => 'Une collection', 'latest' => 'Nouveautés', 'sale' => 'En promotion', 'best' => 'Meilleures ventes'];

    public const STORE_FIELDS = ['name' => 'Nom', 'email' => 'E-mail', 'phone' => 'Téléphone', 'address' => 'Adresse'];

    /** Replace every widget placeholder in sanitized builder HTML. */
    public static function renderAll(?string $html): string
    {
        $html = (string) $html;
        if (! str_contains($html, 'data-ce-')) {
            return $html;
        }

        $html = self::renderImages($html);

        $loops = 0;

        return preg_replace_callback('#<div\b([^>]*\bdata-ce-(?:widget|collection)="[^"]*"[^>]*)>\s*</div>#i', function ($m) use (&$loops) {
            preg_match_all('/\s([a-z][a-z0-9-]*)="([^"]*)"/i', ' '.$m[1], $pairs, PREG_SET_ORDER);
            $attrs = [];
            foreach ($pairs as [, $name, $value]) {
                $attrs[strtolower($name)] = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }

            $params = [];
            foreach ($attrs as $name => $value) {
                if (str_starts_with($name, 'data-ce-')) {
                    $params[substr($name, 8)] = $value;
                }
            }
            // Older blocks only carried data-ce-collection.
            $type = $params['widget'] ?? 'products';
            if (! isset($params['widget'])) {
                $params['source'] = 'collection';
            }
            // Each loop paginates with its own query parameter (?ce1=2, ?ce2=3…).
            $params['instance'] = $type === 'loop' ? (string) ++$loops : '1';

            $inner = self::render($type, $params);
            $wrapper = collect(['id', 'class'])->filter(fn ($a) => isset($attrs[$a]))
                ->map(fn ($a) => $a.'="'.e($attrs[$a]).'"')->implode(' ');

            return '<div '.trim($wrapper.' data-ce-rendered="'.e($type).'"').'>'.$inner.'</div>';
        }, $html);
    }

    /**
     * <img data-ce-image="logo|product:slug|collection:slug"> takes its picture from the store,
     * <img data-ce-link="/url|@dynamic"> is wrapped in a link (URL checked here).
     */
    private static function renderImages(string $html): string
    {
        $memo = [];

        return preg_replace_callback('#<img\b[^>]*\bdata-ce-(?:image|link)="[^"]*"[^>]*>#i', function ($m) use (&$memo) {
            $tag = $m[0];
            $attr = fn (string $name) => preg_match('/\s'.$name.'="([^"]*)"/i', $tag, $a) ? html_entity_decode($a[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';

            $source = $attr('data-ce-image');
            $resolved = $source !== '' ? ($memo[$source] ??= self::dynamicImage($source)) : null;
            if ($resolved && $resolved['src']) {
                $src = 'src="'.e($resolved['src']).'"';
                $tag = preg_match('/\ssrc="[^"]*"/i', $tag)
                    ? preg_replace('/\ssrc="[^"]*"/i', ' '.$src, $tag, 1)
                    : preg_replace('/^<img\b/i', '<img '.$src, $tag, 1);
            }

            $link = $attr('data-ce-link');
            $href = $link === '@dynamic' ? ($resolved['href'] ?? null) : Menu::safeUrl($link);
            if (! $href) {
                return $tag;
            }
            $blank = $attr('data-ce-link-blank') === 'true' ? ' target="_blank" rel="noopener noreferrer"' : '';

            return '<a href="'.e($href).'"'.$blank.' class="ce-image-link">'.$tag.'</a>';
        }, $html);
    }

    /** @return array{src: ?string, href: ?string}|null */
    private static function dynamicImage(string $source): ?array
    {
        [$type, $slug] = array_pad(explode(':', $source, 2), 2, '');

        return match ($type) {
            'logo' => ['src' => ($logo = Setting::get('store.logo')) ? Storage::disk('public')->url($logo) : null, 'href' => route('home')],
            'product' => ($product = Product::query()->active()->where('slug', $slug)->with(['images' => fn ($q) => $q->orderBy('position')->limit(1)])->first(['id', 'slug']))
                ? ['src' => $product->images->first()?->url(), 'href' => route('products.show', $product->slug)]
                : null,
            'collection' => ($collection = Collection::query()->where('is_published', true)->where('slug', $slug)->first(['id', 'slug', 'image_path']))
                ? ['src' => $collection->imageUrl(), 'href' => route('collections.show', $collection->slug)]
                : null,
            default => null,
        };
    }

    /** @param  array<string, string>  $p */
    public static function render(string $type, array $p): string
    {
        if (! in_array($type, self::TYPES, true)) {
            return '';
        }

        $limit = fn (int $default, int $max = 12) => max(1, min($max, (int) ($p['limit'] ?? $default) ?: $default));
        $columns = max(1, min(6, (int) ($p['columns'] ?? 4) ?: 4));
        $text = fn (string $key, string $default = '') => mb_substr(trim((string) ($p[$key] ?? $default)), 0, 300);

        if ($type === 'loop') {
            return BuilderLoop::render($p);
        }

        $view = match ($type) {
            'products' => ['products', ['products' => self::products($p['source'] ?? 'latest', (string) ($p['collection'] ?? ''), $limit(4)), 'columns' => $columns]],
            'product' => ['products', ['products' => Product::query()->active()->forCard()->where('slug', (string) ($p['product'] ?? ''))->limit(1)->get(), 'columns' => 1]],
            'collections' => ['collections', ['collections' => Collection::query()->where('is_published', true)->withCount('products')->orderBy('title')->limit($limit(6))->get(), 'columns' => $columns]],
            'posts' => ['posts', ['posts' => BlogPost::query()->published()->latest('published_at')->limit($limit(3))->get(['id', 'title', 'slug', 'excerpt', 'image_path', 'published_at']), 'columns' => $columns]],
            'megamenu' => ['megamenu', ['links' => Menu::resolved(self::menuHandle($p['handle'] ?? '')), 'drawer' => ($p['layout'] ?? '') === 'drawer']],
            'menu' => ['menu', ['links' => Menu::resolved(in_array($p['handle'] ?? '', ['main-menu', 'footer'], true) ? $p['handle'] : (preg_match('/^[a-z0-9-]{1,60}$/', $p['handle'] ?? '') ? $p['handle'] : 'main-menu')), 'vertical' => ($p['layout'] ?? '') === 'vertical']],
            'logo' => ['logo', ['store' => Setting::group('store')]],
            'icons' => ['icons', []],
            'search' => ['search', []],
            'store' => ['store', ['field' => array_key_exists($p['field'] ?? '', self::STORE_FIELDS) ? $p['field'] : 'name', 'store' => Setting::group('store')]],
            'copyright' => ['copyright', ['store' => Setting::group('store')]],
            'announcement' => ['announcement', ['text' => (string) (Setting::get('theme.announcement') ?? '')]],
            'newsletter' => ['newsletter', ['heading' => $text('heading', 'Inscrivez-vous à notre newsletter'), 'text' => $text('text')]],
        };

        return view('site.widgets.'.$view[0], $view[1] + ['cols' => self::gridClass($columns)])->render();
    }

    private static function menuHandle(string $handle): string
    {
        return preg_match('/^[a-z0-9-]{1,60}$/', $handle) ? $handle : 'main-menu';
    }

    /** Literal classes so Tailwind keeps them. */
    public static function gridClass(int $columns): string
    {
        return match ($columns) {
            1 => 'grid-cols-1',
            2 => 'grid-cols-2',
            3 => 'grid-cols-2 md:grid-cols-3',
            5 => 'grid-cols-2 md:grid-cols-3 lg:grid-cols-5',
            6 => 'grid-cols-2 md:grid-cols-3 lg:grid-cols-6',
            default => 'grid-cols-2 md:grid-cols-4',
        };
    }

    private static function products(string $source, string $collection, int $limit)
    {
        $query = Product::query()->active()->forCard()->limit($limit);

        return match ($source) {
            'collection' => ($c = Collection::query()->where('slug', $collection)->where('is_published', true)->first())
                ? $c->products()->active()->forCard()->limit($limit)->get()
                : collect(),
            'sale' => $query->whereHas('variants', fn ($q) => $q->whereColumn('compare_at_price', '>', 'price'))->latest('products.id')->get(),
            'best' => $query->orderByDesc(
                OrderItem::query()->selectRaw('coalesce(sum(order_items.quantity), 0)')
                    ->join('product_variants', 'product_variants.id', '=', 'order_items.variant_id')
                    ->whereColumn('product_variants.product_id', 'products.id')
            )->get(),
            default => $query->latest('products.id')->get(),
        };
    }

    /** Editor dropdown data. */
    public static function editorOptions(): array
    {
        return [
            'collections' => Collection::query()->orderBy('title')->limit(200)->get(['slug', 'title'])->map(fn ($c) => ['id' => $c->slug, 'label' => $c->title])->all(),
            'products' => Product::query()->active()->orderBy('title')->limit(300)->get(['slug', 'title'])->map(fn ($p) => ['id' => $p->slug, 'label' => $p->title])->all(),
            'menus' => Menu::query()->orderBy('title')->limit(50)->get(['handle', 'title'])->map(fn ($m) => ['id' => $m->handle, 'label' => $m->title])->all(),
            'sources' => collect(self::SOURCES)->map(fn ($l, $k) => ['id' => $k, 'label' => $l])->values()->all(),
            'images' => self::imageOptions(),
            'links' => self::linkOptions(),
            'storeFields' => collect(self::STORE_FIELDS)->map(fn ($l, $k) => ['id' => $k, 'label' => $l])->values()->all(),
            'loop' => [
                'cards' => BuilderLoop::editorCards(),
                'sources' => PageTemplate::CARD_SOURCES,
                'queries' => BuilderLoop::QUERIES,
                'sorts' => BuilderLoop::SORTS,
                'pagination' => BuilderLoop::PAGINATION,
                'fields' => BuilderLoop::FIELDS + LayoutTemplate::FIELDS,
            ],
        ];
    }

    /** Dynamic image choices for the editor, with a preview URL. */
    private static function imageOptions(): array
    {
        $logo = Setting::get('store.logo');
        $options = [['id' => 'logo', 'label' => 'Logo de la boutique', 'src' => $logo ? Storage::disk('public')->url($logo) : null]];

        Product::query()->active()->orderBy('title')->limit(300)
            ->with(['images' => fn ($q) => $q->select(['id', 'product_id', 'path', 'external_url', 'position'])->orderBy('position')])
            ->get(['id', 'title', 'slug'])
            ->each(function (Product $p) use (&$options) {
                $options[] = ['id' => 'product:'.$p->slug, 'label' => 'Produit : '.$p->title, 'src' => $p->images->first()?->url()];
            });

        Collection::query()->orderBy('title')->limit(200)->get(['id', 'title', 'slug', 'image_path'])
            ->each(function (Collection $c) use (&$options) {
                $options[] = ['id' => 'collection:'.$c->slug, 'label' => 'Collection : '.$c->title, 'src' => $c->imageUrl()];
            });

        return $options;
    }

    /** Ready-made link targets for the editor (stored as plain URLs). */
    private static function linkOptions(): array
    {
        return [
            ['id' => '/', 'label' => 'Accueil'],
            ['id' => '/collections/all', 'label' => 'Tous les produits'],
            ...Collection::query()->where('is_published', true)->orderBy('title')->limit(200)->get(['title', 'slug'])
                ->map(fn ($c) => ['id' => '/collections/'.$c->slug, 'label' => 'Collection : '.$c->title])->all(),
            ...Product::query()->active()->orderBy('title')->limit(300)->get(['title', 'slug'])
                ->map(fn ($p) => ['id' => '/produits/'.$p->slug, 'label' => 'Produit : '.$p->title])->all(),
            ...Page::query()->where('is_published', true)->orderBy('title')->limit(100)->get(['title', 'slug'])
                ->map(fn ($p) => ['id' => '/pages/'.$p->slug, 'label' => 'Page : '.$p->title])->all(),
        ];
    }
}
