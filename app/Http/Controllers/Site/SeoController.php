<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Collection;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use XMLWriter;

/** robots.txt, sitemap.xml, llms.txt (AI assistants) and the Google Shopping (Merchant Center) product feed. */
class SeoController extends Controller
{
    /** Crawlers that collect pages to train AI models (blocked by « Bloquer l'entraînement des IA »). */
    public const AI_TRAINING_BOTS = ['GPTBot', 'ClaudeBot', 'anthropic-ai', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'Bytespider', 'meta-externalagent', 'Amazonbot'];

    /** Products listed in llms.txt (the most important first). */
    private const LLMS_MAX_PRODUCTS = 300;

    public function robots(): Response
    {
        $lines = ['User-agent: *'];
        if (self::isPrivate()) {
            $lines[] = 'Disallow: /';
        } else {
            foreach (['/admin', '/panier', '/commande', '/compte', '/recherche', '/feeds/'] as $path) {
                $lines[] = 'Disallow: '.$path;
            }
            if (Setting::get('google.block_ai_training')) {
                foreach (self::AI_TRAINING_BOTS as $bot) {
                    $lines[] = '';
                    $lines[] = 'User-agent: '.$bot;
                    $lines[] = 'Disallow: /';
                }
            }
            $lines[] = '';
            $lines[] = 'Sitemap: '.route('seo.sitemap');
        }

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(): Response
    {
        abort_if(self::isPrivate(), 404);

        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('urlset');
        $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');

        $add = function (string $url, $updatedAt = null) use ($xml) {
            $xml->startElement('url');
            $xml->writeElement('loc', $url);
            if ($updatedAt) {
                $xml->writeElement('lastmod', $updatedAt->toAtomString());
            }
            $xml->endElement();
        };

        $add(route('home'));
        Collection::query()->where('is_published', true)->select(['id', 'slug', 'updated_at'])
            ->lazyById(500)->each(fn ($c) => $add(route('collections.show', $c->slug), $c->updated_at));
        Product::query()->active()->select(['id', 'slug', 'updated_at'])
            ->lazyById(500)->each(fn ($p) => $add(route('products.show', $p->slug), $p->updated_at));
        Page::query()->where('is_published', true)->when(Page::homeId(), fn ($q, $id) => $q->whereKeyNot($id))->select(['id', 'slug', 'updated_at'])
            ->lazyById(500)->each(fn ($p) => $add(route('pages.show', $p->slug), $p->updated_at));

        $xml->endElement();

        return response($xml->outputMemory(), 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * llms.txt (llmstxt.org): the store in Markdown for AI assistants (ChatGPT, Claude, Gemini,
     * Perplexity…): what it sells, its collections, products with prices, and its pages.
     */
    public function llms(): Response
    {
        abort_if(self::isPrivate() || ! Setting::get('google.llms_enabled'), 404);

        $store = Setting::group('store');
        $line = fn (string $text) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $summary = $line((string) Setting::get('google.llms_summary')) ?: 'Boutique en ligne '.$store['name'].'.';

        $out = ['# '.$line((string) $store['name']), '', '> '.$summary, ''];
        $contact = array_filter([
            $store['email'] ? 'E-mail : '.$store['email'] : null,
            $store['phone'] ? 'Téléphone : '.$store['phone'] : null,
            $store['address'] ? 'Adresse : '.$line((string) $store['address']) : null,
            'Devise : '.($store['currency'] ?: 'MAD'),
            'Site : '.route('home'),
        ]);
        $out[] = implode("\n", array_map(fn ($c) => '- '.$c, $contact));

        $collections = Collection::query()->where('is_published', true)->orderBy('title')->limit(100)->get(['id', 'title', 'slug', 'description', 'seo_description']);
        if ($collections->isNotEmpty()) {
            $out[] = '';
            $out[] = '## Collections';
            $out[] = '';
            foreach ($collections as $c) {
                $about = Str::limit($line((string) ($c->seo_description ?: $c->description)), 160);
                $out[] = '- ['.$line($c->title).']('.route('collections.show', $c->slug).')'.($about !== '' ? ' : '.$about : '');
            }
        }

        $products = Product::query()->active()->forCard()->addSelect(['products.product_type', 'products.seo_description'])
            ->byPosition()->limit(self::LLMS_MAX_PRODUCTS)->get();
        if ($products->isNotEmpty()) {
            $out[] = '';
            $out[] = '## Produits';
            $out[] = '';
            foreach ($products as $p) {
                $details = array_filter([
                    Money::format($p->minPriceCents()),
                    $p->available ? null : 'épuisé',
                    $p->product_type ? $line((string) $p->product_type) : null,
                    $p->vendor ? $line((string) $p->vendor) : null,
                ]);
                $about = Str::limit($line((string) $p->seo_description), 160);
                $out[] = '- ['.$line($p->title).']('.route('products.show', $p->slug).') : '.implode(' · ', $details).($about !== '' ? '. '.$about : '');
            }
        }

        $pages = Page::query()->where('is_published', true)->orderBy('title')->limit(100)->get(['id', 'title', 'slug', 'seo_description']);
        if ($pages->isNotEmpty()) {
            $out[] = '';
            $out[] = '## Pages';
            $out[] = '';
            foreach ($pages as $page) {
                $about = Str::limit($line((string) $page->seo_description), 160);
                $out[] = '- ['.$line($page->title).']('.route('pages.show', $page->slug).')'.($about !== '' ? ' : '.$about : '');
            }
        }

        $out[] = '';
        $out[] = '## Optional';
        $out[] = '';
        $out[] = '- [Plan du site]('.route('seo.sitemap').') : toutes les pages de la boutique';

        return response(implode("\n", $out)."\n", 200, ['Content-Type' => 'text/markdown; charset=UTF-8']);
    }

    /** Google Merchant Center feed (RSS 2.0, one item per variant). The URL carries a secret key. */
    public function googleFeed(Request $request): Response
    {
        $key = (string) Setting::get('google.feed_key');
        abort_if($key === '' || ! hash_equals($key, (string) $request->query('cle', '')), 404);

        $store = Setting::group('store');
        $currency = (string) ($store['currency'] ?: 'MAD');
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('rss');
        $xml->writeAttribute('version', '2.0');
        $xml->writeAttribute('xmlns:g', 'http://base.google.com/ns/1.0');
        $xml->startElement('channel');
        $xml->writeElement('title', (string) $store['name']);
        $xml->writeElement('link', route('home'));
        $xml->writeElement('description', $store['name'].' — produits');

        Product::query()->active()->with(['images', 'variants'])->lazyById(200)->each(function (Product $product) use ($xml, $currency, $store) {
            $images = $product->images->sortBy('position')->values();
            $description = Str::limit(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $product->description), ENT_QUOTES | ENT_HTML5, 'UTF-8'))), 4900, '…');

            foreach ($product->variants->sortBy('position') as $variant) {
                /** @var ProductVariant $variant */
                $variantTitle = $variant->title();
                $image = ($variant->image_id ? $images->firstWhere('id', $variant->image_id) : null) ?? $images->first();
                $onSale = $variant->compare_at_price && $variant->compare_at_price > $variant->price;

                $xml->startElement('item');
                $xml->writeElement('g:id', (string) $variant->id);
                $xml->writeElement('g:item_group_id', (string) $product->id);
                $xml->writeElement('g:title', Str::limit($product->title.($variantTitle && $product->variants->count() > 1 ? ' - '.$variantTitle : ''), 150, ''));
                $xml->writeElement('g:description', $description !== '' ? $description : $product->title);
                $xml->writeElement('g:link', route('products.show', $product->slug).($product->variants->count() > 1 ? '?variante='.$variant->id : ''));
                if ($image) {
                    $xml->writeElement('g:image_link', url($image->url()));
                    foreach ($images->where('id', '!=', $image->id)->take(10) as $extra) {
                        $xml->writeElement('g:additional_image_link', url($extra->url()));
                    }
                }
                $xml->writeElement('g:availability', $variant->isAvailable() ? 'in_stock' : 'out_of_stock');
                $xml->writeElement('g:price', Money::toDecimal($onSale ? $variant->compare_at_price : $variant->price).' '.$currency);
                if ($onSale) {
                    $xml->writeElement('g:sale_price', Money::toDecimal($variant->price).' '.$currency);
                }
                $xml->writeElement('g:condition', 'new');
                $xml->writeElement('g:brand', (string) ($product->vendor ?: $store['name']));
                if ($variant->barcode) {
                    $xml->writeElement('g:gtin', (string) $variant->barcode);
                }
                if ($variant->sku) {
                    $xml->writeElement('g:mpn', (string) $variant->sku);
                }
                if (! $variant->barcode && ! $variant->sku) {
                    $xml->writeElement('g:identifier_exists', 'no');
                }
                if ($product->product_type) {
                    $xml->writeElement('g:product_type', (string) $product->product_type);
                }
                if ($variant->weight_grams) {
                    $xml->writeElement('g:shipping_weight', $variant->weight_grams.' g');
                }
                $xml->endElement();
            }
        });

        $xml->endElement();
        $xml->endElement();

        return response($xml->outputMemory(), 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'X-Robots-Tag' => 'noindex']);
    }

    private static function isPrivate(): bool
    {
        return Setting::get('storefront.visibility') === 'private';
    }
}
