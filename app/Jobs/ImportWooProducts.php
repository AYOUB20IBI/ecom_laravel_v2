<?php

namespace App\Jobs;

use App\Actions\AdjustStock;
use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Html;
use App\Support\Money;
use App\Support\ProductImages;
use App\Support\WooCommerce;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * WooCommerce product CSV (queue): simple and variable products with their variations,
 * categories (« Vêtements > Femmes »), tags, brands, prices (promo → prix barré), stock,
 * weight, images downloaded from their URLs (« Images ») or kept as links (« Images externes »).
 *
 * A product is matched by the SKU of the parent or of one of its variations, then by name:
 * importing the same file again updates it (images are only downloaded for a product without any).
 */
class ImportWooProducts extends CsvImport
{
    public int $timeout = 3600;

    public static function taskType(): string
    {
        return 'products-woo.import';
    }

    public static function label(): string
    {
        return 'Import des produits (WooCommerce)';
    }

    protected function logAction(): string
    {
        return 'product.imported';
    }

    protected function columns(): array
    {
        return WooCommerce::COLUMNS;
    }

    /** A parent and its variations: variations point to it with « Parent » = « id:12 » or its SKU. */
    protected function groups(): array
    {
        $rows = iterator_to_array($this->records(), false);

        $keyOf = [];
        foreach ($rows as $i => $row) {
            if (self::type($row) !== 'variation') {
                $key = ($row['id'] ?? '') !== '' ? 'id:'.$row['id'] : (($row['sku'] ?? '') !== '' ? 'sku:'.Str::lower($row['sku']) : 'row:'.$i);
                $keyOf['id:'.($row['id'] ?? '')] ??= $key;
                if (($row['sku'] ?? '') !== '') {
                    $keyOf['sku:'.Str::lower($row['sku'])] = $key;
                }
            }
        }

        $groups = [];
        foreach ($rows as $i => $row) {
            if (self::type($row) === 'variation') {
                $parent = trim($row['parent'] ?? '');
                $ref = str_starts_with(Str::lower($parent), 'id:') ? 'id:'.trim(substr($parent, 3)) : 'sku:'.Str::lower($parent);
                $key = $keyOf[$ref] ?? 'orphan:'.$parent;
                $groups[$key][] = $row;
            } else {
                $key = ($row['id'] ?? '') !== '' ? 'id:'.$row['id'] : (($row['sku'] ?? '') !== '' ? 'sku:'.Str::lower($row['sku']) : 'row:'.$i);
                // Parent first, before its variations.
                $groups[$key] = [$row, ...($groups[$key] ?? [])];
            }
        }

        // Summary lists names, not internal keys.
        $named = [];
        foreach ($groups as $key => $group) {
            $label = Str::limit($group[0]['name'] ?? '', 60, '') ?: $key;
            $named[isset($named[$label]) ? $label.' ('.$key.')' : $label] = $group;
        }

        return $named;
    }

    protected function importItem(string $handle, array $rows): bool
    {
        $parent = $rows[0];
        $type = self::type($parent);
        if ($type === 'variation') {
            throw new InvalidArgumentException('variation sans produit parent');
        }
        if (! in_array($type, ['simple', 'variable'], true)) {
            throw new InvalidArgumentException("type « {$type} » non pris en charge");
        }

        $name = Str::limit(strip_tags($parent['name'] ?? ''), 190, '');
        if ($name === '') {
            throw new InvalidArgumentException('nom manquant');
        }
        $variations = $type === 'variable' ? array_slice($rows, 1, 100) : [];

        $product = $this->find($parent, $variations, $name) ?? new Product;
        $created = ! $product->exists;
        if ($product->trashed()) {
            $product->restore();
        }

        $status = match (trim($parent['published'] ?? '1')) {
            '1' => ProductStatus::Active,
            default => ProductStatus::Draft,
        };
        $description = Html::clean($parent['description'] ?? '') ?? Html::clean($parent['short_description'] ?? '');
        $short = Str::limit(trim(html_entity_decode(strip_tags($parent['short_description'] ?? ''))), 320, '');

        $product->fill([
            'title' => $name,
            'slug' => $product->slug ?: Product::uniqueSlug($name),
            'description' => $description ?? $product->description,
            'status' => $status,
            'vendor' => Str::limit(WooCommerce::split($parent['brands'] ?? '')[0] ?? '', 120, '') ?: $product->vendor,
            'tags' => ($parent['tags'] ?? '') !== '' ? collect(WooCommerce::split($parent['tags']))->map(fn ($t) => Str::limit($t, 40, ''))->unique()->take(50)->values()->all() : ($product->tags ?? []),
            'seo_description' => $short ?: $product->seo_description,
            'published_at' => $status === ProductStatus::Active ? ($product->published_at ?? now()) : null,
        ])->save();

        if (($parent['categories'] ?? '') !== '') {
            $product->categories()->syncWithoutDetaching($this->categories($parent['categories']));
            $product->product_type ??= Str::limit(trim((string) last(explode('>', WooCommerce::split($parent['categories'])[0] ?? ''))), 120, '') ?: null;
            $product->save();
        }

        // Gallery of the parent, then the picture of each variation.
        $urls = WooCommerce::split($parent['images'] ?? '');
        foreach ($variations as $row) {
            $urls[] = WooCommerce::split($row['images'] ?? '')[0] ?? null;
        }
        $images = ProductImages::attach($product, array_values(array_unique(array_filter($urls))), WooCommerce::split($parent['external_images'] ?? ''));

        if ($type === 'simple' || ! $variations) {
            $this->variant($product, $parent, [], 1, $images);
            $product->options()->delete();
        } else {
            $names = $this->options($product, $parent, $variations);
            foreach ($variations as $position => $row) {
                $values = array_map(fn ($n) => $this->attribute($row, $n), $names);
                // A variation without weight uses the parent's (WooCommerce does the same).
                if (trim($row['weight'] ?? '') === '') {
                    $row['weight'] = $parent['weight'] ?? '';
                }
                $this->variant($product, $row, $values, $position + 1, $images);
            }
        }

        return $created;
    }

    private static function type(array $row): string
    {
        $types = array_map('trim', explode(',', Str::lower($row['type'] ?? 'simple')));
        foreach (['variation', 'variable', 'simple', 'grouped', 'external'] as $type) {
            if (in_array($type, $types, true)) {
                return $type;
            }
        }

        return $types[0] ?: 'simple';
    }

    private function find(array $parent, array $variations, string $name): ?Product
    {
        $skus = array_filter([$parent['sku'] ?? '', ...array_column($variations, 'sku')]);
        if ($skus && $variant = ProductVariant::whereIn('sku', $skus)->first()) {
            return Product::withTrashed()->find($variant->product_id);
        }

        return Product::withTrashed()->where('slug', Str::slug($name))->first();
    }

    /** « Vêtements > Femmes, Accessoires » → ids of the deepest categories (created when missing). */
    private function categories(string $value): array
    {
        $ids = [];
        foreach (array_slice(WooCommerce::split($value), 0, 20) as $path) {
            $parentId = null;
            foreach (array_slice(array_filter(array_map('trim', explode('>', $path))), 0, 5) as $name) {
                $name = Str::limit(html_entity_decode($name), 120, '');
                $category = Category::where('parent_id', $parentId)->where('name', $name)->first()
                    ?? Category::create(['parent_id' => $parentId, 'name' => $name, 'slug' => Category::uniqueSlug($name)]);
                $parentId = $category->id;
            }
            if ($parentId) {
                $ids[] = $parentId;
            }
        }

        return array_values(array_unique($ids));
    }

    /** Options from the parent's attributes (values on the parent, or collected from the variations). */
    private function options(Product $product, array $parent, array $variations): array
    {
        $names = [];
        $product->options()->delete();
        foreach ([1, 2, 3] as $n) {
            $name = Str::limit(trim($parent["attribute{$n}_name"] ?? ''), 60, '');
            if ($name === '') {
                continue;
            }
            $values = WooCommerce::split($parent["attribute{$n}_values"] ?? '');
            foreach ($variations as $row) {
                $values[] = $this->attribute($row, $name);
            }
            $values = collect($values)->filter()->map(fn ($v) => Str::limit($v, 60, ''))->unique()->values()->take(100)->all();

            $product->options()->create(['name' => $name, 'values' => $values, 'position' => count($names) + 1]);
            $names[] = $name;
        }

        return $names;
    }

    /** Value of attribute « $name » on a variation row (its columns may be in another order). */
    private function attribute(array $row, string $name): ?string
    {
        foreach ([1, 2, 3] as $n) {
            if (Str::lower(trim($row["attribute{$n}_name"] ?? '')) === Str::lower($name)) {
                return Str::limit(WooCommerce::split($row["attribute{$n}_values"] ?? '')[0] ?? '', 60, '') ?: null;
            }
        }

        return null;
    }

    /** @param  array<string, int>  $images */
    private function variant(Product $product, array $row, array $values, int $position, array $images): void
    {
        $sku = Str::limit(trim($row['sku'] ?? ''), 80, '') ?: null;
        $values = array_pad($values, 3, null);

        $variant = ($sku ? ProductVariant::where('sku', $sku)->first() : null)
            ?? $product->variants()->where('option1', $values[0])->where('option2', $values[1])->where('option3', $values[2])->first()
            ?? new ProductVariant;
        if ($variant->exists && $variant->product_id !== $product->id) {
            throw new InvalidArgumentException("SKU « {$sku} » déjà utilisé par un autre produit");
        }

        $regular = self::money($row['regular_price'] ?? '');
        $sale = self::money($row['sale_price'] ?? '');
        $onSale = $sale !== null && $regular !== null && $sale < $regular;
        $stock = trim($row['stock'] ?? '');
        $imageUrl = WooCommerce::split($row['images'] ?? '')[0] ?? null;

        $variant->fill([
            'product_id' => $product->id,
            'option1' => $values[0],
            'option2' => $values[1],
            'option3' => $values[2],
            'sku' => $sku,
            'price' => $onSale ? $sale : ($regular ?? $sale ?? 0),
            'compare_at_price' => $onSale ? $regular : null,
            'track_inventory' => $stock !== '',
            'continue_selling' => in_array(Str::lower(trim($row['backorders'] ?? '0')), ['1', 'notify', 'yes', 'oui'], true),
            'weight_grams' => is_numeric(str_replace(',', '.', $row['weight'] ?? '')) ? (int) round((float) str_replace(',', '.', $row['weight']) * 1000) : $variant->weight_grams,
            'image_id' => $imageUrl && isset($images[$imageUrl]) ? $images[$imageUrl] : $variant->image_id,
            'position' => $position,
        ])->save();

        if ($stock !== '' && is_numeric($stock)) {
            app(AdjustStock::class)->set($variant, (int) $stock, 'import');
        }
    }

    private static function money(string $value): ?int
    {
        $value = trim($value);

        return $value === '' || ! is_numeric(str_replace([',', ' '], ['.', ''], $value)) ? null : Money::toCents($value);
    }
}
