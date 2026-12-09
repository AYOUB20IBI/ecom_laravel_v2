<?php

namespace App\Support;

use App\Models\BlogPost;
use App\Models\Collection;
use App\Models\OrderItem;
use App\Models\Page;
use App\Models\PageTemplate;
use App\Models\Product;
use Dom\HTMLDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/**
 * Grille / Carrousel de boucle (b7al Elementor Pro "Loop Grid"): a card template
 * (PageTemplate kind "card") repeated for each product, collection, article or page.
 * Card elements carry data-ce-bind="field"; values are filled here, never from the HTML.
 */
class BuilderLoop
{
    /** Dynamic fields a card can show, per source. */
    public const FIELDS = [
        'products' => [
            'title' => 'Titre', 'image' => 'Image', 'url' => 'Lien', 'price' => 'Prix', 'compare_price' => 'Prix barré',
            'badge' => 'Badge (promo / épuisé)', 'vendor' => 'Fournisseur', 'type' => 'Type de produit', 'excerpt' => 'Description courte',
        ],
        'collections' => ['title' => 'Titre', 'image' => 'Image', 'url' => 'Lien', 'count' => 'Nombre de produits', 'excerpt' => 'Description'],
        'posts' => ['title' => 'Titre', 'image' => 'Image', 'url' => 'Lien', 'date' => 'Date', 'excerpt' => 'Extrait'],
        'pages' => ['title' => 'Titre', 'url' => 'Lien', 'excerpt' => 'Description'],
    ];

    /** Product queries (data-ce-query). */
    public const QUERIES = ['all' => 'Tous les produits', 'latest' => 'Nouveautés', 'sale' => 'En promotion', 'best' => 'Meilleures ventes', 'collection' => 'Une collection'];

    public const SORTS = [
        'products' => ['newest' => 'Plus récents', 'oldest' => 'Plus anciens', 'price_asc' => 'Prix croissant', 'price_desc' => 'Prix décroissant', 'title' => 'Titre A → Z'],
        'collections' => ['title' => 'Titre A → Z', 'newest' => 'Plus récentes'],
        'posts' => ['newest' => 'Plus récents', 'oldest' => 'Plus anciens', 'title' => 'Titre A → Z'],
        'pages' => ['title' => 'Titre A → Z', 'newest' => 'Plus récentes'],
    ];

    public const PAGINATION = ['none' => 'Aucune', 'numbers' => 'Numéros', 'prevnext' => 'Précédent / Suivant'];

    /** Built-in card per source: used when no card template is chosen, and as the starter of a new one. */
    public const STARTERS = [
        'products' => [
            'html' => '<div class="ce-card"><a class="ce-card__cover" data-ce-bind="url" href="#"></a><div class="ce-card__media"><img class="ce-card__img" data-ce-bind="image" src="" alt=""><span class="ce-card__badge" data-ce-bind="badge">-20%</span></div><div class="ce-card__body"><p class="ce-card__meta" data-ce-bind="vendor">Fournisseur</p><h3 class="ce-card__title" data-ce-bind="title">Titre du produit</h3><p class="ce-card__price"><span data-ce-bind="price">199,00 MAD</span> <s class="ce-card__compare" data-ce-bind="compare_price">249,00 MAD</s></p></div></div>',
            'css' => self::BASE_CSS.'.ce-card__media{position:relative;aspect-ratio:4/5;overflow:hidden;border-radius:var(--store-radius);background-color:rgba(0,0,0,.04)}.ce-card__badge{position:absolute;top:12px;left:12px;padding:4px 10px;border-radius:999px;background-color:var(--store-accent);color:#fff;font-size:11px;font-weight:600;text-transform:uppercase}.ce-card__body{padding-top:12px}.ce-card__meta{margin:0 0 4px;font-size:11px;letter-spacing:.14em;text-transform:uppercase;color:rgba(0,0,0,.45)}.ce-card__title{margin:0;font-size:15px;font-weight:500;line-height:1.35}.ce-card:hover .ce-card__title{text-decoration:underline;text-underline-offset:4px}.ce-card__price{margin:6px 0 0;font-weight:600}.ce-card__compare{margin-left:6px;font-size:13px;font-weight:400;color:rgba(0,0,0,.45)}',
        ],
        'collections' => [
            'html' => '<div class="ce-card ce-card--overlay"><a class="ce-card__cover" data-ce-bind="url" href="#"></a><img class="ce-card__img" data-ce-bind="image" src="" alt=""><div class="ce-card__shade"></div><div class="ce-card__caption"><h3 class="ce-card__title" data-ce-bind="title">Nom de la collection</h3><p class="ce-card__meta"><span data-ce-bind="count">12</span> produit(s)</p></div></div>',
            'css' => self::BASE_CSS.'.ce-card--overlay{aspect-ratio:4/5;overflow:hidden;border-radius:var(--store-radius);background-color:rgba(0,0,0,.06);color:#fff}.ce-card--overlay .ce-card__img{position:absolute;top:0;left:0}.ce-card__shade{position:absolute;top:0;left:0;width:100%;height:100%;background-image:linear-gradient(0deg,rgba(0,0,0,.6) 0%,rgba(0,0,0,0) 60%)}.ce-card__caption{position:absolute;left:0;right:0;bottom:0;padding:20px}.ce-card--overlay .ce-card__title{margin:0;font-size:20px;font-weight:600}.ce-card--overlay .ce-card__meta{margin:4px 0 0;font-size:13px;opacity:.85}',
        ],
        'posts' => [
            'html' => '<div class="ce-card"><a class="ce-card__cover" data-ce-bind="url" href="#"></a><div class="ce-card__media"><img class="ce-card__img" data-ce-bind="image" src="" alt=""></div><div class="ce-card__body"><p class="ce-card__meta" data-ce-bind="date">8 décembre 2026</p><h3 class="ce-card__title" data-ce-bind="title">Titre de l\'article</h3><p class="ce-card__excerpt" data-ce-bind="excerpt">Un court extrait de l\'article.</p></div></div>',
            'css' => self::BASE_CSS.'.ce-card__media{aspect-ratio:3/2;overflow:hidden;border-radius:var(--store-radius);background-color:rgba(0,0,0,.04)}.ce-card__body{padding-top:12px}.ce-card__meta{margin:0 0 4px;font-size:12px;color:rgba(0,0,0,.5)}.ce-card__title{margin:0;font-size:18px;font-weight:600}.ce-card:hover .ce-card__title{text-decoration:underline}.ce-card__excerpt{margin:6px 0 0;font-size:14px;color:rgba(0,0,0,.6)}',
        ],
        'pages' => [
            'html' => '<div class="ce-card ce-card--box"><a class="ce-card__cover" data-ce-bind="url" href="#"></a><h3 class="ce-card__title" data-ce-bind="title">Titre de la page</h3><p class="ce-card__excerpt" data-ce-bind="excerpt">Description de la page.</p><span class="ce-card__more">Lire la suite →</span></div>',
            'css' => self::BASE_CSS.'.ce-card--box{padding:24px;border:1px solid rgba(0,0,0,.08);border-radius:var(--store-radius);transition:border-color .2s}.ce-card--box:hover{border-color:rgba(0,0,0,.3)}.ce-card--box .ce-card__title{margin:0;font-size:18px;font-weight:600}.ce-card--box .ce-card__excerpt{margin:8px 0 16px;font-size:14px;color:rgba(0,0,0,.6)}.ce-card__more{font-size:14px;font-weight:600}',
        ],
    ];

    /**
     * Shared card rules: the whole card is clickable through an empty cover link
     * (.ce-card__cover), so buttons and other links can still sit inside the card.
     */
    private const BASE_CSS = '.ce-card{position:relative;display:block;height:100%}.ce-card__cover{position:absolute;top:0;left:0;width:100%;height:100%;z-index:1}.ce-card a:not(.ce-card__cover),.ce-card button{position:relative;z-index:2}.ce-card__img{display:block;width:100%;height:100%;object-fit:cover;transition:transform .5s}.ce-card:hover .ce-card__img{transform:scale(1.03)}';

    /** @var array<string, bool> card CSS already printed in this request */
    private static array $printedCss = [];

    /** @param  array<string, string>  $p  whitelisted data-ce-* parameters */
    public static function render(array $p): string
    {
        $source = array_key_exists($p['source'] ?? '', self::FIELDS) ? $p['source'] : 'products';
        $carousel = ($p['layout'] ?? '') === 'carousel';
        $int = fn (string $key, int $default, int $min, int $max) => max($min, min($max, is_numeric($p[$key] ?? null) ? (int) $p[$key] : $default));

        $perPage = $int('limit', 8, 1, 24);
        $offset = $int('offset', 0, 0, 100);
        $pagination = ! $carousel && array_key_exists($p['pagination'] ?? '', self::PAGINATION) ? $p['pagination'] : 'none';
        $pageName = 'ce'.$int('instance', 1, 1, 50);
        $page = $pagination === 'none' ? 1 : max(1, min(1000, (int) request()->query($pageName, 1)));

        $query = self::query($source, $p);
        if ($query === null) {
            return self::empty($p);
        }

        $items = (clone $query)->offset($offset + ($page - 1) * $perPage)->limit($perPage)->get();
        $paginator = $pagination === 'none'
            ? null
            : (new LengthAwarePaginator($items, max(0, (clone $query)->toBase()->getCountForPagination() - $offset), $perPage, $page, [
                'path' => request()->url(), 'pageName' => $pageName,
            ]))->withQueryString();

        if ($items->isEmpty()) {
            return self::empty($p);
        }

        [$html, $css, $cssKey] = self::card($source, (string) ($p['template'] ?? ''));
        $cards = self::fill($html, $items->map(fn ($item) => self::normalize($source, $item))->all());

        $printCss = ! isset(self::$printedCss[$cssKey]);
        self::$printedCss[$cssKey] = true;

        return view('site.widgets.loop', [
            'cards' => $cards,
            'css' => $printCss ? $css : '',
            'carousel' => $carousel,
            'paginator' => $paginator,
            'pagination' => $pagination,
            'style' => sprintf('--ce-cols:%d;--ce-cols-md:%d;--ce-cols-sm:%d;--ce-gap:%dpx',
                $int('columns', 4, 1, 6), $int('columns-tablet', 2, 1, 4), $int('columns-mobile', 1, 1, 3), $int('gap', 24, 0, 80)),
            'arrows' => ($p['arrows'] ?? 'true') === 'true',
            'dots' => ($p['dots'] ?? '') === 'true',
            'autoplay' => ($p['autoplay'] ?? '') === 'true' ? $int('interval', 5, 2, 20) * 1000 : 0,
        ])->render();
    }

    /** Builder query for a source, or null when it cannot match anything (unknown collection). */
    private static function query(string $source, array $p): Builder|Relation|null
    {
        $sort = array_key_exists($p['sort'] ?? '', self::SORTS[$source]) ? $p['sort'] : array_key_first(self::SORTS[$source]);

        if ($source === 'products') {
            $mode = array_key_exists($p['query'] ?? '', self::QUERIES) ? $p['query'] : 'all';
            if ($mode === 'collection') {
                $collection = Collection::query()->where('is_published', true)->where('slug', (string) ($p['collection'] ?? ''))->first();
                if (! $collection) {
                    return null;
                }
                $query = $collection->products()->getQuery();
            } else {
                $query = Product::query();
            }
            $query->active()->forCard()->addSelect(['products.product_type', 'products.seo_description']);

            if ($mode === 'sale') {
                $query->whereHas('variants', fn ($q) => $q->whereColumn('compare_at_price', '>', 'price'));
            }
            if ($mode === 'best') {
                return $query->orderByDesc(
                    OrderItem::query()->selectRaw('coalesce(sum(order_items.quantity), 0)')
                        ->join('product_variants', 'product_variants.id', '=', 'order_items.variant_id')
                        ->whereColumn('product_variants.product_id', 'products.id')
                )->orderByDesc('products.id');
            }
            if ($mode === 'latest') {
                $sort = 'newest';
            }

            return match ($sort) {
                'oldest' => $query->orderBy('products.id'),
                'price_asc' => $query->orderBy('min_price')->orderBy('products.id'),
                'price_desc' => $query->orderByDesc('min_price')->orderBy('products.id'),
                'title' => $query->orderBy('products.title'),
                default => $query->orderByDesc('products.id'),
            };
        }

        $query = match ($source) {
            'collections' => Collection::query()->where('is_published', true)->withCount('products'),
            'posts' => BlogPost::query()->published(),
            default => Page::query()->where('is_published', true),
        };

        return match ($sort) {
            'title' => $query->orderBy('title'),
            'oldest' => $query->orderBy($source === 'posts' ? 'published_at' : 'id'),
            default => $query->orderByDesc($source === 'posts' ? 'published_at' : 'id'),
        };
    }

    /** @return array<string, ?string> every field of one item, as display text / URLs */
    public static function normalize(string $source, mixed $item): array
    {
        return match ($source) {
            'products' => (function (Product $product) {
                $price = $product->minPriceCents();
                $compare = $product->compareAtCents();
                $onSale = $compare && $compare > $price;

                return [
                    'title' => $product->title,
                    'url' => route('products.show', $product->slug),
                    'image' => $product->images->sortBy('position')->first()?->url(),
                    'price' => Money::format($price),
                    'compare_price' => $onSale ? Money::format($compare) : null,
                    'badge' => ! $product->available ? 'Épuisé' : ($onSale ? '-'.(int) round(($compare - $price) * 100 / $compare).'%' : null),
                    'vendor' => $product->vendor,
                    'type' => $product->product_type,
                    'excerpt' => $product->seo_description,
                ];
            })($item),
            'collections' => [
                'title' => $item->title,
                'url' => route('collections.show', $item->slug),
                'image' => $item->imageUrl(),
                'count' => (string) ($item->products_count ?? 0),
                'excerpt' => $item->description ? Str::limit(strip_tags((string) $item->description), 160) : null,
            ],
            'posts' => [
                'title' => $item->title,
                'url' => url('/blog/'.$item->slug),
                'image' => $item->imageUrl(),
                'date' => $item->published_at?->translatedFormat('j F Y'),
                'excerpt' => $item->excerpt,
            ],
            default => [
                'title' => $item->title,
                'url' => route('pages.show', $item->slug),
                'excerpt' => $item->seo_description,
            ],
        };
    }

    /** Example values for the card editor preview. */
    public static function sample(string $source): array
    {
        $query = self::query($source, ['sort' => array_key_first(self::SORTS[$source])]);
        // Prefer an item with a picture, so the card preview looks real.
        $item = match ($source) {
            'products' => (clone $query)->whereHas('images')->first(),
            'collections', 'posts' => (clone $query)->whereNotNull('image_path')->first(),
            default => null,
        } ?? $query?->first();

        return $item ? self::normalize($source, $item) : [
            'title' => 'Titre', 'url' => '#', 'image' => null, 'price' => Money::format(19900), 'compare_price' => Money::format(24900),
            'badge' => '-20%', 'vendor' => 'Fournisseur', 'type' => 'Type', 'excerpt' => 'Un court texte de présentation.',
            'count' => '12', 'date' => now()->translatedFormat('j F Y'),
        ];
    }

    /** @return array{0: string, 1: string, 2: string} card html, css and a key to print the css once */
    private static function card(string $source, string $templateId): array
    {
        if (ctype_digit($templateId)) {
            $template = PageTemplate::query()->where('kind', 'card')->find((int) $templateId, ['id', 'html', 'css', 'custom_css']);
            if ($template && trim((string) $template->html) !== '') {
                return [(string) $template->html, trim($template->css."\n".$template->custom_css), 'template-'.$template->id];
            }
        }

        return [PageBuilder::cleanHtml(self::STARTERS[$source]['html']), self::STARTERS[$source]['css'], 'starter-'.$source];
    }

    /**
     * Repeat the card for each item: elements with data-ce-bind get the item's value
     * (text, image src, link href) or are removed when the item has no value.
     *
     * @param  array<int, array<string, ?string>>  $items
     */
    public static function fill(string $html, array $items): array
    {
        $doc = HTMLDocument::createFromString('<!DOCTYPE html><html><body><div id="ce-card-root">'.$html.'</div></body></html>', LIBXML_NOERROR);
        $root = $doc->getElementById('ce-card-root');
        $cards = [];

        foreach ($items as $item) {
            $card = $root->cloneNode(true);
            foreach (iterator_to_array($card->querySelectorAll('[data-ce-bind]')) as $el) {
                $field = $el->getAttribute('data-ce-bind');
                $el->removeAttribute('data-ce-bind');
                $value = $item[$field] ?? null;

                if ($field === 'url') {
                    if (strtolower($el->tagName) === 'a') {
                        $el->setAttribute('href', $value ?? '#');
                        // Empty cover link: screen readers announce the item's title.
                        if (trim($el->textContent) === '') {
                            $el->setAttribute('aria-label', (string) ($item['title'] ?? ''));
                        }
                    }

                    continue;
                }
                if ($value === null || $value === '') {
                    $el->remove();

                    continue;
                }
                if (strtolower($el->tagName) === 'img') {
                    $el->setAttribute('src', $field === 'image' ? $value : '');
                    $el->setAttribute('alt', (string) ($item['title'] ?? ''));
                    $el->setAttribute('loading', 'lazy');
                } else {
                    $el->textContent = $value;
                }
            }
            $cards[] = $card->innerHTML;
        }

        return $cards;
    }

    private static function empty(array $p): string
    {
        $message = mb_substr(trim((string) ($p['empty'] ?? '')), 0, 200);

        return $message === '' ? '' : '<p class="ce-loop__empty">'.e($message).'</p>';
    }

    /** Card templates for the editor's "Modèle de carte" list. */
    public static function editorCards(): array
    {
        return PageTemplate::query()->where('kind', 'card')->orderBy('name')->limit(100)->get(['id', 'name', 'source'])
            ->map(fn (PageTemplate $t) => ['id' => (string) $t->id, 'label' => $t->name, 'source' => $t->cardSource()])->all();
    }
}
