<?php

namespace App\Actions\Feeds;

use App\Actions\AdjustStock;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ScheduledImport;
use App\Support\Feeds\FeedException;
use App\Support\Spreadsheet\SheetReader;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Applies a supplier file (CSV or Excel) of a scheduled import: each row is matched by SKU,
 * barcode or product handle and only the chosen fields are written (stock, prices, position).
 * Empty cells change nothing; a row with an invalid value is skipped whole. Rows are applied
 * by chunks, each in a transaction that locks its variants and products in id order.
 */
class ApplyFeed
{
    public const MAX_ROWS = 50000;

    private const CHUNK = 500;

    /** Examples kept in the run details (not found, invalid, price changes). */
    private const SAMPLE = 20;

    private const PRICE_SAMPLE = 100;

    public function __construct(private AdjustStock $stock) {}

    /**
     * First rows and the columns found, to check the settings before saving.
     *
     * @return array{columns: list<string>, rows: list<array<string, string>>, missing: list<string>}
     */
    public function preview(ScheduledImport $feed, string $path): array
    {
        $rows = [];
        foreach (SheetReader::rows($path, 5, $feed->sheet ?: null) as $row) {
            $rows[] = $row;
        }
        $columns = array_keys($rows[0] ?? []);

        return ['columns' => $columns, 'rows' => $rows, 'missing' => $this->missingColumns($feed, $columns)];
    }

    /** @return list<string> expected columns that are not in the file */
    public function missingColumns(ScheduledImport $feed, array $columns): array
    {
        $expected = [$feed->column('key'), ...array_map(fn ($f) => $feed->column($f), $this->fields($feed))];

        return array_values(array_diff($expected, $columns));
    }

    /**
     * @return array{rows: int, updated: int, unchanged: int, not_found: int, invalid: int,
     *     details: array{not_found: list<string>, invalid: list<string>, prices: list<array{sku: string, from: int, to: int}>}}
     */
    public function handle(ScheduledImport $feed, string $path): array
    {
        $fields = $this->fields($feed);
        if ($fields === []) {
            throw new FeedException('Aucun champ à mettre à jour n\'est coché.');
        }

        $result = ['rows' => 0, 'updated' => 0, 'unchanged' => 0, 'not_found' => 0, 'invalid' => 0,
            'details' => ['not_found' => [], 'invalid' => [], 'prices' => []]];
        $chunk = [];
        $line = 1;
        foreach (SheetReader::rows($path, self::MAX_ROWS, $feed->sheet ?: null) as $row) {
            $line++;
            if ($result['rows'] === 0) {
                $this->checkColumns($feed, $fields, array_keys($row));
            }
            $result['rows']++;
            $chunk[] = [$line, $row];
            if (count($chunk) >= self::CHUNK) {
                $this->applyChunk($feed, $fields, $chunk, $result);
                $chunk = [];
            }
        }
        if ($chunk !== []) {
            $this->applyChunk($feed, $fields, $chunk, $result);
        }

        if ($result['rows'] === 0) {
            throw new FeedException($feed->sheet
                ? 'Aucune ligne lue : la feuille « '.$feed->sheet.' » est introuvable ou vide.'
                : 'Le fichier ne contient aucune ligne.');
        }

        return $result;
    }

    /** @return list<string> */
    private function fields(ScheduledImport $feed): array
    {
        return array_values(array_intersect(array_keys(ScheduledImport::FIELDS), $feed->update_fields ?? []));
    }

    private function checkColumns(ScheduledImport $feed, array $fields, array $columns): void
    {
        $key = $feed->column('key');
        if (! in_array($key, $columns, true)) {
            throw new FeedException('Colonne « '.$key.' » introuvable dans le fichier. Colonnes trouvées : '.Str::limit(implode(', ', $columns), 300).'.');
        }
        $present = array_filter($fields, fn ($f) => in_array($feed->column($f), $columns, true));
        if ($present === []) {
            throw new FeedException('Aucune des colonnes à mettre à jour n\'est dans le fichier ('.implode(', ', array_map(fn ($f) => $feed->column($f), $fields)).').');
        }
    }

    /** @param  list<array{0: int, 1: array<string, string>}>  $chunk */
    private function applyChunk(ScheduledImport $feed, array $fields, array $chunk, array &$result): void
    {
        $keyColumn = $feed->column('key');
        $keys = collect($chunk)->map(fn ($r) => trim((string) ($r[1][$keyColumn] ?? '')))->filter()->unique()->values();

        DB::transaction(function () use ($feed, $fields, $chunk, $keyColumn, $keys, &$result) {
            [$variantsByKey, $productsByKey] = $this->lockTargets($feed, $keys);

            foreach ($chunk as [$line, $row]) {
                $key = trim((string) ($row[$keyColumn] ?? ''));
                if ($key === '') {
                    $this->invalid($result, "Ligne {$line} : « {$keyColumn} » vide.");

                    continue;
                }

                $product = $productsByKey[$key] ?? null;
                $variants = $feed->match_by === 'handle'
                    ? ($product && $product->variants->count() === 1 ? $product->variants : collect())
                    : ($variantsByKey[$key] ?? collect());
                $product ??= $variants->first()?->product;
                if (! $product) {
                    $result['not_found']++;
                    if (count($result['details']['not_found']) < self::SAMPLE) {
                        $result['details']['not_found'][] = Str::limit($key, 80);
                    }

                    continue;
                }

                $values = [];
                foreach ($fields as $field) {
                    $cell = trim((string) ($row[$feed->column($field)] ?? ''));
                    if ($cell === '') {
                        continue;
                    }
                    $value = $this->parse($field, $cell);
                    if ($value === false) {
                        $this->invalid($result, "Ligne {$line} ({$key}) : valeur « ".Str::limit($cell, 30).' » invalide pour '.mb_strtolower(ScheduledImport::FIELDS[$field][0]).'.');

                        continue 2;
                    }
                    $values[$field] = $value;
                }
                if (array_intersect_key($values, ['stock' => 1, 'price' => 1, 'compare_at_price' => 1, 'cost' => 1]) && $variants->isEmpty()) {
                    $this->invalid($result, "Ligne {$line} ({$key}) : produit à plusieurs variantes, utilisez le SKU pour le stock et les prix.");

                    continue;
                }

                $changed = $this->applyRow($product, $variants, $values, $result);
                $changed ? $result['updated']++ : $result['unchanged']++;
            }
        }, 3);
    }

    /**
     * Variants (by SKU / barcode) or products (by handle) of the chunk, locked in id order.
     *
     * @return array{0: array<string, Collection<int, ProductVariant>>, 1: array<string, Product>}
     */
    private function lockTargets(ScheduledImport $feed, Collection $keys): array
    {
        if ($keys->isEmpty()) {
            return [[], []];
        }

        if ($feed->match_by === 'handle') {
            $products = Product::query()->whereIn('slug', $keys)->orderBy('id')->lockForUpdate()->get();
            $variants = ProductVariant::query()->whereIn('product_id', $products->pluck('id'))->orderBy('id')->lockForUpdate()->get()->groupBy('product_id');
            foreach ($products as $product) {
                $product->setRelation('variants', $variants[$product->id] ?? collect());
            }

            return [[], $products->keyBy('slug')->all()];
        }

        $column = $feed->match_by === 'barcode' ? 'barcode' : 'sku';
        $variants = ProductVariant::query()->whereIn($column, $keys)->orderBy('id')->lockForUpdate()->get();
        $products = Product::query()->whereIn('id', $variants->pluck('product_id')->unique())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $variants = $variants->filter(fn ($v) => isset($products[$v->product_id])) // archived in the trash: skipped
            ->each(fn ($v) => $v->setRelation('product', $products[$v->product_id]));

        return [$variants->groupBy(fn ($v) => (string) $v->{$column})->all(), []];
    }

    /** @param  array<string, int|null>  $values */
    private function applyRow(Product $product, Collection $variants, array $values, array &$result): bool
    {
        $changed = false;

        foreach ($variants as $variant) {
            foreach (['price', 'compare_at_price', 'cost'] as $field) {
                if (array_key_exists($field, $values)) {
                    $variant->{$field} = $values[$field];
                }
            }
            if ($variant->isDirty('price') && count($result['details']['prices']) < self::PRICE_SAMPLE) {
                $result['details']['prices'][] = ['sku' => (string) ($variant->sku ?: $variant->id), 'from' => (int) $variant->getOriginal('price'), 'to' => (int) $variant->price];
            }
            if ($variant->isDirty()) {
                $variant->save();
                $changed = true;
            }

            if (array_key_exists('stock', $values) && $variant->stock !== $values['stock']) {
                $fresh = $this->stock->set($variant, $values['stock'], 'sync');
                $variant->stock = $fresh->stock;
                $variant->syncOriginalAttribute('stock');
                $changed = true;
            }
        }

        if (array_key_exists('position', $values) && $product->position !== $values['position']) {
            $product->position = $values['position'];
            $product->save();
            $changed = true;
        }

        return $changed;
    }

    /** Cell → value: stock int, money in cents (« 0 » / « - » clears an optional price), position. false = invalid. */
    private function parse(string $field, string $cell): int|null|false
    {
        return match ($field) {
            'stock' => preg_match('/^-?\d{1,6}([.,]0+)?$/', $cell) ? max(-99999, (int) $cell) : false,
            'position' => in_array($cell, ['0', '-'], true) ? null : (preg_match('/^\d{1,6}([.,]0+)?$/', $cell) ? (int) $cell : false),
            'price' => ($cents = self::cents($cell)) === null || $cents === 0 ? false : $cents,
            default => in_array($cell, ['0', '-'], true) ? null : (self::cents($cell) ?? false),
        };
    }

    /** « 1 299,90 », « 1,299.90 », « 129.9 MAD » → cents (integers only); null = not a price. */
    public static function cents(string $value): ?int
    {
        $value = preg_replace('/[^\d,.\-]/u', '', $value) ?? '';
        if ($value === '' || str_starts_with($value, '-')) {
            return null;
        }
        if (str_contains($value, ',') && str_contains($value, '.')) {
            // The first separator groups the thousands.
            $value = strrpos($value, ',') > strrpos($value, '.') ? str_replace('.', '', $value) : str_replace(',', '', $value);
        }
        $value = str_replace(',', '.', $value);
        if (! preg_match('/^(\d{1,8})(?:\.(\d+))?$/', $value, $m)) {
            return null;
        }
        $decimals = substr(str_pad($m[2] ?? '', 3, '0'), 0, 3);

        return (int) $m[1] * 100 + intdiv((int) $decimals + 5, 10);
    }

    private function invalid(array &$result, string $message): void
    {
        $result['invalid']++;
        if (count($result['details']['invalid']) < self::SAMPLE) {
            $result['details']['invalid'][] = $message;
        }
    }
}
