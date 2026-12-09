<?php

namespace App\Jobs;

use App\Actions\AdjustStock;
use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Html;
use App\Support\Money;
use App\Support\ProductImages;
use Illuminate\Support\Str;

/**
 * CSV import (queue). Rows sharing a `handle` are variants of one product.
 * Existing products (same handle/slug) are updated; variants are matched by SKU.
 */
class ImportProducts extends CsvImport
{
    public const COLUMNS = [
        'handle', 'title', 'description', 'status', 'vendor', 'type', 'tags',
        'option1_name', 'option1_value', 'option2_name', 'option2_value', 'option3_name', 'option3_value',
        'sku', 'barcode', 'price', 'compare_at_price', 'cost', 'stock', 'weight_grams',
        'images', 'images_external', 'position', 'seo_title', 'seo_description',
    ];

    public static function taskType(): string
    {
        return 'products.import';
    }

    public static function label(): string
    {
        return 'Import des produits';
    }

    protected function logAction(): string
    {
        return 'product.imported';
    }

    /** Empty cell keeps the current position; « 0 » or « - » removes it. */
    public static function position(?string $value, ?int $current): ?int
    {
        $value = trim((string) $value);
        if ($value === '') {
            return $current;
        }
        if (in_array($value, ['0', '-'], true)) {
            return null;
        }

        return ctype_digit($value) && (int) $value <= 999999 ? (int) $value : $current;
    }

    protected function importItem(string $handle, array $rows): bool
    {
        return $this->importProduct($handle, $rows, app(AdjustStock::class));
    }

    private function importProduct(string $handle, array $rows, AdjustStock $adjustStock): bool
    {
        $first = $rows[0];
        $product = Product::withTrashed()->firstOrNew(['slug' => $handle]);
        $created = ! $product->exists;
        if ($product->trashed()) {
            $product->restore();
        }

        $status = ProductStatus::tryFrom(strtolower($first['status'] ?? '')) ?? ProductStatus::Draft;
        $product->fill([
            'title' => Str::limit($first['title'] ?: ($product->title ?? $handle), 190, ''),
            'description' => array_key_exists('description', $first) && $first['description'] !== '' ? Html::clean($first['description']) : $product->description,
            'status' => $status,
            'vendor' => Str::limit($first['vendor'] ?? '', 120, '') ?: $product->vendor,
            'product_type' => Str::limit($first['type'] ?? '', 120, '') ?: $product->product_type,
            'position' => self::position($first['position'] ?? null, $product->position),
            'seo_title' => self::seo($first['seo_title'] ?? null, $product->seo_title, 70),
            'seo_description' => self::seo($first['seo_description'] ?? null, $product->seo_description, 320),
            'tags' => ($first['tags'] ?? '') !== '' ? collect(explode(',', $first['tags']))->map(fn ($t) => Str::limit(trim($t), 40, ''))->filter()->values()->take(50)->all() : ($product->tags ?? []),
            'published_at' => $status === ProductStatus::Active ? ($product->published_at ?? now()) : null,
        ])->save();

        $this->metafields()->import('product', $product->id, $first);

        // Options from the first row's names + all row values.
        $options = [];
        foreach ([1, 2, 3] as $n) {
            $name = Str::limit($first["option{$n}_name"] ?? '', 60, '');
            if ($name !== '') {
                $values = collect($rows)->pluck("option{$n}_value")->filter()->map(fn ($v) => Str::limit($v, 60, ''))->unique()->values()->all();
                $options[] = ['name' => $name, 'values' => $values, 'position' => $n];
            }
        }
        if ($options) {
            $product->options()->delete();
            foreach ($options as $option) {
                $product->options()->create($option);
            }
        }

        foreach (array_slice($rows, 0, 100) as $position => $row) {
            $sku = Str::limit($row['sku'] ?? '', 80, '') ?: null;
            $variant = ($sku ? ProductVariant::where('sku', $sku)->where('product_id', $product->id)->first() : null)
                ?? $product->variants()
                    ->where('option1', ($row['option1_value'] ?? '') ?: null)
                    ->where('option2', ($row['option2_value'] ?? '') ?: null)
                    ->where('option3', ($row['option3_value'] ?? '') ?: null)
                    ->first()
                ?? new ProductVariant(['product_id' => $product->id]);

            $variant->fill([
                'option1' => Str::limit($row['option1_value'] ?? '', 60, '') ?: null,
                'option2' => Str::limit($row['option2_value'] ?? '', 60, '') ?: null,
                'option3' => Str::limit($row['option3_value'] ?? '', 60, '') ?: null,
                'sku' => $sku,
                'barcode' => Str::limit($row['barcode'] ?? '', 80, '') ?: null,
                'price' => Money::toCents($row['price'] ?? '0'),
                'compare_at_price' => ($row['compare_at_price'] ?? '') !== '' ? Money::toCents($row['compare_at_price']) : null,
                'cost' => ($row['cost'] ?? '') !== '' ? Money::toCents($row['cost']) : null,
                'weight_grams' => ($row['weight_grams'] ?? '') !== '' ? max(0, (int) $row['weight_grams']) : null,
                'position' => $position + 1,
            ])->save();

            $this->metafields()->import('variant', $variant->id, $row);

            if (($row['stock'] ?? '') !== '' && is_numeric($row['stock'])) {
                $adjustStock->set($variant, (int) $row['stock'], 'import');
            }
        }

        // « images »: downloaded and stored; « images_external »: kept as links.
        ProductImages::attach($product, ProductImages::split($first['images'] ?? ''), ProductImages::split($first['images_external'] ?? ''));

        return $created;
    }
}
