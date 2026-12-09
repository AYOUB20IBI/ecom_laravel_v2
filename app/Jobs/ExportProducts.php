<?php

namespace App\Jobs;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Money;
use App\Support\Spreadsheet\Text;

/** CSV export (queue). Same columns as the import, so a file can be re-imported. */
class ExportProducts extends CsvExport
{
    public static function type(): string
    {
        return 'produits';
    }

    public static function taskType(): string
    {
        return 'products.export';
    }

    public static function label(): string
    {
        return 'Export des produits';
    }

    protected function total(): ?int
    {
        return ProductVariant::whereHas('product')->count();
    }

    protected function header(): array
    {
        return [...ImportProducts::COLUMNS, ...$this->metafields()->headers('product'), ...$this->metafields()->headers('variant')];
    }

    protected function rows(callable $write): void
    {
        Product::query()->with(['options', 'variants', 'images'])->orderBy('id')->chunk(200, function ($products) use ($write) {
            $mf = $this->metafields();
            $productValues = $mf->values('product', $products->pluck('id'));
            $variantValues = $mf->values('variant', $products->flatMap->variants->pluck('id'));

            foreach ($products as $product) {
                $names = $product->options->pluck('name')->all();
                foreach ($product->variants as $i => $variant) {
                    $write([
                        $product->slug,
                        $i === 0 ? $product->title : '',
                        $i === 0 ? (string) $product->description : '',
                        $i === 0 ? $product->status->value : '',
                        $i === 0 ? (string) $product->vendor : '',
                        $i === 0 ? (string) $product->product_type : '',
                        $i === 0 ? implode(', ', $product->tags ?? []) : '',
                        $names[0] ?? '', (string) $variant->option1,
                        $names[1] ?? '', (string) $variant->option2,
                        $names[2] ?? '', (string) $variant->option3,
                        Text::of($variant->sku), Text::of($variant->barcode),
                        Money::toDecimal($variant->price),
                        $variant->compare_at_price === null ? '' : Money::toDecimal($variant->compare_at_price),
                        $variant->cost === null ? '' : Money::toDecimal($variant->cost),
                        $variant->stock,
                        (string) $variant->weight_grams,
                        // Uploaded pictures (absolute links) and external links, on the product's first row.
                        $i === 0 ? $product->images->whereNull('external_url')->map(fn ($img) => url($img->url()))->implode(', ') : '',
                        $i === 0 ? $product->images->whereNotNull('external_url')->map(fn ($img) => $img->external_url)->implode(', ') : '',
                        $i === 0 ? (string) $product->position : '',
                        $i === 0 ? (string) $product->seo_title : '',
                        $i === 0 ? (string) $product->seo_description : '',
                        // Champs méta: the product's on its first row, the variant's on each row.
                        ...$mf->cells('product', $productValues, $product->id, blank: $i > 0),
                        ...$mf->cells('variant', $variantValues, $variant->id),
                    ]);
                }
            }
        });
    }
}
