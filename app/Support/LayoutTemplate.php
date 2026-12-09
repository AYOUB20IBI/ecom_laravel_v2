<?php

namespace App\Support;

use App\Models\Collection;
use App\Models\PageTemplate;
use App\Models\Product;
use App\Models\Setting;
use Closure;
use Dom\HTMLDocument;

/**
 * Modèle de mise en page d'une fiche produit / page collection (b7al les modèles de thème Shopify):
 * a builder template (PageTemplate kind « product » / « collection ») with dynamic blocks.
 * Elements carry data-ce-bind="field": text fields get the value, blocks (galerie, panier…)
 * get the storefront partial rendered on the server. Never values from the HTML itself.
 */
class LayoutTemplate
{
    /** Dynamic fields, per layout kind (label shown in the builder). */
    public const FIELDS = [
        'product' => [
            'title' => 'Titre', 'vendor' => 'Fournisseur', 'type' => 'Type de produit', 'sku' => 'SKU', 'image' => 'Image principale',
            'breadcrumb' => 'Fil d\'Ariane', 'gallery' => 'Galerie', 'price' => 'Prix', 'buy' => 'Options et « Ajouter au panier »',
            'description' => 'Description', 'details' => 'Livraison et paiement', 'similar' => 'Vous aimerez aussi',
        ],
        'collection' => [
            'title' => 'Titre', 'count' => 'Nombre de produits', 'image' => 'Image',
            'breadcrumb' => 'Fil d\'Ariane', 'description' => 'Description', 'products' => 'Produits (filtres, tri, grille)',
        ],
    ];

    /** Fields rendered from a storefront partial (resources/views/site/{kind}/{block}.blade.php). */
    public const BLOCKS = [
        'product' => ['breadcrumb', 'gallery', 'price', 'buy', 'description', 'details', 'similar'],
        'collection' => ['breadcrumb', 'description', 'products'],
    ];

    /** Starting layout of a new template: the same page as the default theme, made of blocks. */
    public const STARTERS = [
        'product' => [
            'html' => '<div class="ce-pdp"><div data-ce-bind="breadcrumb" class="ce-pdp__crumbs"></div><div class="ce-pdp__grid"><div data-ce-bind="gallery" class="ce-pdp__media"></div><div class="ce-pdp__info"><p data-ce-bind="vendor" class="ce-pdp__vendor">Fournisseur</p><h1 data-ce-bind="title" class="ce-pdp__title">Titre du produit</h1><div data-ce-bind="price"></div><div data-ce-bind="buy"></div><div data-ce-bind="description"></div><div data-ce-bind="details"></div></div></div><div data-ce-bind="similar"></div></div>',
            'css' => '.ce-pdp{max-width:1280px;margin:0 auto;padding:32px 24px 48px}.ce-pdp__crumbs{margin-bottom:24px}.ce-pdp__grid{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,1fr);gap:64px}.ce-pdp__vendor{margin:0;font-size:12px;letter-spacing:.16em;text-transform:uppercase;color:rgba(0,0,0,.5)}.ce-pdp__title{margin:8px 0 0;font-size:36px;font-weight:700;line-height:1.15;letter-spacing:-.01em}@media (max-width:1023px){.ce-pdp__grid{grid-template-columns:minmax(0,1fr);gap:40px}.ce-pdp__title{font-size:30px}}',
        ],
        'collection' => [
            'html' => '<div class="ce-plp"><div class="ce-plp__head"><div data-ce-bind="breadcrumb" class="ce-plp__crumbs"></div><h1 data-ce-bind="title" class="ce-plp__title">Nom de la collection</h1><div data-ce-bind="description"></div></div><div data-ce-bind="products"></div></div>',
            'css' => '.ce-plp__head{max-width:1280px;margin:0 auto;padding:48px 24px 0}.ce-plp__crumbs{margin-bottom:16px}.ce-plp__title{margin:0;font-size:48px;font-weight:700;letter-spacing:-.01em}@media (max-width:767px){.ce-plp__title{font-size:30px}}',
        ],
    ];

    public const DEFAULT_SETTING = ['product' => 'product_template_id', 'collection' => 'collection_template_id'];

    /** Template used by a product / collection: its own choice, else the store default, else none (thème par défaut). */
    public static function for(Product|Collection $model): ?PageTemplate
    {
        $kind = $model instanceof Product ? 'product' : 'collection';
        $ids = array_filter([$model->template_id ?? null, Setting::get('storefront.'.self::DEFAULT_SETTING[$kind])]);

        foreach ($ids as $id) {
            $template = PageTemplate::query()->where('kind', $kind)->find((int) $id, ['id', 'kind', 'html', 'css', 'custom_css']);
            if ($template && trim((string) $template->html) !== '') {
                return $template;
            }
        }

        return null;
    }

    /** Templates of a kind, for the « Modèle » lists (id => name). */
    public static function options(string $kind): array
    {
        return PageTemplate::query()->where('kind', $kind)->orderBy('name')->limit(200)->pluck('name', 'id')
            ->mapWithKeys(fn ($name, $id) => [(string) $id => $name])->all();
    }

    /**
     * Page HTML: text fields filled, blocks rendered by $block(name) once each, builder widgets rendered.
     *
     * @param  array<string, ?string>  $values  text values (title, vendor…) and image URLs
     * @param  Closure(string): string  $block
     */
    public static function render(PageTemplate $template, array $values, Closure $block): string
    {
        $blocks = self::BLOCKS[$template->kind] ?? [];
        $doc = HTMLDocument::createFromString('<!DOCTYPE html><html><body><div id="ce-layout-root">'.$template->html.'</div></body></html>', LIBXML_NOERROR);
        $root = $doc->getElementById('ce-layout-root');
        $used = [];

        foreach (iterator_to_array($root->querySelectorAll('[data-ce-bind]')) as $el) {
            $field = $el->getAttribute('data-ce-bind');
            $el->removeAttribute('data-ce-bind');

            if (in_array($field, $blocks, true)) {
                // The element stays (its classes / styles from the builder), its content becomes the block.
                $el->textContent = '@@ce-block-'.$field.'@@';
                $used[$field] = true;

                continue;
            }

            $value = $values[$field] ?? null;
            if ($value === null || $value === '') {
                $el->remove();

                continue;
            }
            if (strtolower($el->tagName) === 'img') {
                $el->setAttribute('src', $value);
                $el->setAttribute('alt', (string) ($values['title'] ?? ''));
            } else {
                $el->textContent = $value;
            }
        }

        $html = PageBuilder::render($root->innerHTML);
        foreach (array_keys($used) as $field) {
            $html = str_replace('@@ce-block-'.$field.'@@', $block($field), $html);
        }

        return $html;
    }

    /** A storefront page using this template (« Aperçu » of the builder), when there is one. */
    public static function previewUrl(PageTemplate $template): ?string
    {
        if ($template->kind === 'collection') {
            $slug = Collection::query()->where('is_published', true)->where('template_id', $template->id)->value('slug')
                ?? Collection::query()->where('is_published', true)->value('slug');

            return $slug ? route('collections.show', $slug) : null;
        }
        $slug = Product::query()->active()->where('template_id', $template->id)->value('slug') ?? Product::query()->active()->value('slug');

        return $slug ? route('products.show', $slug) : null;
    }

    /** Example values for the builder preview. */
    public static function sample(string $kind): array
    {
        if ($kind === 'collection') {
            $collection = Collection::query()->where('is_published', true)->withCount('products')->first();

            return ['title' => $collection->title ?? 'Nom de la collection', 'count' => (string) ($collection->products_count ?? 12), 'image' => $collection?->imageUrl()];
        }

        $product = Product::query()->active()->whereHas('images')->with(['images', 'variants'])->first() ?? Product::query()->active()->with(['images', 'variants'])->first();

        return [
            'title' => $product->title ?? 'Titre du produit', 'vendor' => $product->vendor ?? 'Fournisseur', 'type' => $product->product_type ?? 'Type',
            'sku' => $product?->variants->first()?->sku ?? 'SKU-001', 'image' => $product?->images->sortBy('position')->first()?->url(),
        ];
    }
}
