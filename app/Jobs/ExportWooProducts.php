<?php

namespace App\Jobs;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Money;
use App\Support\WooCommerce;

/**
 * Products as a WooCommerce CSV (WordPress › Produits › Importer). One option-less variant =
 * « simple » product; otherwise a « variable » parent (SKU = handle) followed by its « variation » rows.
 */
class ExportWooProducts extends CsvExport
{
    public static function type(): string
    {
        return 'produits-woocommerce';
    }

    public static function taskType(): string
    {
        return 'products-woo.export';
    }

    public static function label(): string
    {
        return 'Export des produits (WooCommerce)';
    }

    protected function total(): ?int
    {
        return ProductVariant::whereHas('product')->count();
    }

    protected function header(): array
    {
        return WooCommerce::header();
    }

    protected function rows(callable $write): void
    {
        $paths = $this->categoryPaths();

        Product::query()->with(['options', 'variants', 'images', 'categories:id'])->orderBy('id')->chunk(100, function ($products) use ($write, $paths) {
            foreach ($products as $product) {
                $imageUrls = $product->images->sortBy('position')->map(fn ($i) => url($i->url()))->values();
                $imageById = $product->images->mapWithKeys(fn ($i) => [$i->id => url($i->url())]);
                $simple = $product->options->isEmpty() && $product->variants->count() <= 1;

                $common = [
                    'name' => $product->title,
                    'published' => $product->status === ProductStatus::Active ? '1' : '0',
                    'featured' => '0',
                    'visibility' => 'visible',
                    'short_description' => (string) $product->seo_description,
                    'description' => (string) $product->description,
                    'tax_status' => 'taxable',
                    'reviews' => '1',
                    'categories' => WooCommerce::join($product->categories->map(fn ($c) => $paths[$c->id] ?? null)->filter()->all()),
                    'tags' => WooCommerce::join($product->tags ?? []),
                    'images' => WooCommerce::join($imageUrls->all()),
                    'brands' => (string) $product->vendor,
                ];

                if ($simple) {
                    $variant = $product->variants->first();
                    $write($this->row(['type' => 'simple', ...$common, ...$this->stockAndPrice($variant)]));

                    continue;
                }

                $parent = ['type' => 'variable', 'sku' => $product->slug, ...$common, 'in_stock' => '1'];
                foreach ($product->options->values() as $n => $option) {
                    $parent['attribute'.($n + 1).'_name'] = $option->name;
                    $parent['attribute'.($n + 1).'_values'] = WooCommerce::join($option->values ?? []);
                    $parent['attribute'.($n + 1).'_visible'] = '1';
                    $parent['attribute'.($n + 1).'_global'] = '0';
                }
                $write($this->row($parent));

                foreach ($product->variants as $position => $variant) {
                    $row = [
                        'type' => 'variation',
                        'name' => $product->title.' - '.collect([$variant->option1, $variant->option2, $variant->option3])->filter()->implode(', '),
                        'published' => '1',
                        'tax_status' => 'taxable',
                        'tax_class' => 'parent',
                        'parent' => $product->slug,
                        'position' => (string) ($position + 1),
                        'images' => $variant->image_id ? ($imageById[$variant->image_id] ?? '') : '',
                        ...$this->stockAndPrice($variant),
                    ];
                    foreach ($product->options->values() as $n => $option) {
                        $row['attribute'.($n + 1).'_name'] = $option->name;
                        $row['attribute'.($n + 1).'_values'] = (string) $variant->{'option'.($n + 1)};
                        $row['attribute'.($n + 1).'_global'] = '0';
                    }
                    $write($this->row($row));
                }
            }
        });
    }

    /** Our price + compare-at price → Woo regular / sale price. */
    private function stockAndPrice(?ProductVariant $variant): array
    {
        if (! $variant) {
            return [];
        }
        $onSale = $variant->compare_at_price !== null && $variant->compare_at_price > $variant->price;

        return [
            'sku' => (string) $variant->sku,
            'regular_price' => Money::toDecimal($onSale ? $variant->compare_at_price : $variant->price),
            'sale_price' => $onSale ? Money::toDecimal($variant->price) : '',
            'in_stock' => ! $variant->track_inventory || $variant->continue_selling || $variant->stock > 0 ? '1' : '0',
            'stock' => $variant->track_inventory ? (string) $variant->stock : '',
            'backorders' => $variant->continue_selling ? '1' : '0',
            'weight' => $variant->weight_grams ? rtrim(rtrim(number_format($variant->weight_grams / 1000, 3, '.', ''), '0'), '.') : '',
        ];
    }

    /** Row in header order (values as text: WooCommerce reads « 149.00 »). */
    private function row(array $values): array
    {
        return array_map(fn ($key) => (string) ($values[$key] ?? ''), array_keys(WooCommerce::COLUMNS));
    }

    /** category id => « Vêtements > Femmes » */
    private function categoryPaths(): array
    {
        $paths = [];
        $stack = [];
        foreach (Category::tree() as $category) {
            $stack[$category['depth']] = $category['name'];
            $paths[$category['id']] = implode(' > ', array_slice($stack, 0, $category['depth'] + 1));
        }

        return $paths;
    }
}
