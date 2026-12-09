<?php

namespace App\Livewire\Admin\Products;

use App\Actions\AdjustStock;
use App\Enums\ProductStatus;
use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Éditeur en masse (tableur b7al Shopify): one row per variant, product fields on the product's
 * first row. Only changed cells are saved; prices are converted to cents on the server,
 * stock goes through AdjustStock (movement « manual »), price changes go to the activity log.
 */
#[Title('Modifier des produits en masse')]
class BulkEditor extends Component
{
    public const MAX_PRODUCTS = 100;

    public const MAX_VARIANTS = 500;

    /** Column key => [label, level (product|variant)] */
    public const COLUMNS = [
        'title' => ['Titre', 'product'],
        'status' => ['Statut', 'product'],
        'product_type' => ['Type', 'product'],
        'vendor' => ['Fournisseur', 'product'],
        'tags' => ['Tags', 'product'],
        'position' => ['Position', 'product'],
        'price' => ['Prix', 'variant'],
        'compare_at_price' => ['Prix barré', 'variant'],
        'cost' => ['Coût', 'variant'],
        'sku' => ['SKU', 'variant'],
        'barcode' => ['Code-barres', 'variant'],
        'stock' => ['Stock', 'variant'],
        'weight_grams' => ['Poids (g)', 'variant'],
        'track_inventory' => ['Suivre le stock', 'variant'],
        'continue_selling' => ['Vendre en rupture', 'variant'],
    ];

    public const DEFAULT_COLUMNS = ['title', 'status', 'price', 'compare_at_price', 'sku', 'stock'];

    /** @var list<int> */
    #[Locked]
    public array $productIds = [];

    /** @var list<string> */
    public array $columns = self::DEFAULT_COLUMNS;

    /** @var array<string, array<string, string|bool>> "p{id}" => fields */
    public array $products = [];

    /** @var array<string, array<string, string|bool>> "v{id}" => fields */
    public array $variants = [];

    // « Ajuster les prix »
    public string $adjustMode = 'percent_up';

    public string $adjustValue = '10';

    public function mount(): void
    {
        $this->authorize('products');

        $ids = collect(explode(',', (string) request()->query('ids', '')))
            ->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->unique()->take(self::MAX_PRODUCTS)->values();
        $this->productIds = Product::query()->whereIn('id', $ids)->orderBy('title')->pluck('id')->all();
        $this->load();
    }

    private function load(): void
    {
        $products = Product::query()->with(['variants' => fn ($q) => $q->orderBy('position')->limit(self::MAX_VARIANTS)])
            ->whereIn('id', $this->productIds)->orderBy('title')->get();

        $this->products = [];
        $this->variants = [];
        foreach ($products as $product) {
            $this->products['p'.$product->id] = [
                'title' => $product->title,
                'status' => $product->status->value,
                'product_type' => (string) $product->product_type,
                'vendor' => (string) $product->vendor,
                'tags' => implode(', ', $product->tags ?? []),
                'position' => (string) $product->position,
            ];
            foreach ($product->variants as $variant) {
                if (count($this->variants) >= self::MAX_VARIANTS) {
                    break 2;
                }
                $this->variants['v'.$variant->id] = self::variantFields($variant);
            }
        }
    }

    private static function variantFields(ProductVariant $variant): array
    {
        return [
            'price' => Money::toDecimal($variant->price),
            'compare_at_price' => $variant->compare_at_price !== null ? Money::toDecimal($variant->compare_at_price) : '',
            'cost' => $variant->cost !== null ? Money::toDecimal($variant->cost) : '',
            'sku' => (string) $variant->sku,
            'barcode' => (string) $variant->barcode,
            'stock' => (string) $variant->stock,
            'weight_grams' => $variant->weight_grams !== null ? (string) $variant->weight_grams : '',
            'track_inventory' => (bool) $variant->track_inventory,
            'continue_selling' => (bool) $variant->continue_selling,
        ];
    }

    public function updatedColumns(): void
    {
        $this->columns = array_values(array_intersect(array_keys(self::COLUMNS), $this->columns)) ?: self::DEFAULT_COLUMNS;
    }

    /** Changes the price column of every row (not saved until « Enregistrer »). */
    public function adjustPrices(): void
    {
        $this->authorize('products');
        $this->validate([
            'adjustMode' => ['required', Rule::in(['percent_up', 'percent_down', 'amount_up', 'amount_down', 'set'])],
            'adjustValue' => Money::rule(),
        ]);

        $value = Money::toCents($this->adjustValue); // percent × 100 or cents
        foreach ($this->variants as $key => $row) {
            if (! preg_match('/^\d{1,8}([.,]\d{1,2})?$/', (string) $row['price'])) {
                continue;
            }
            $price = Money::toCents((string) $row['price']);
            $new = match ($this->adjustMode) {
                'percent_up' => $price + intdiv($price * $value + 5000, 10000),
                'percent_down' => $price - intdiv($price * $value + 5000, 10000),
                'amount_up' => $price + $value,
                'amount_down' => $price - $value,
                'set' => $value,
            };
            $this->variants[$key]['price'] = Money::toDecimal(max(0, $new));
        }
        if (! in_array('price', $this->columns, true)) {
            $this->columns[] = 'price';
            $this->updatedColumns();
        }

        $this->dispatch('close-modal', name: 'adjust-prices');
        $this->dispatch('toast', message: 'Prix ajustés : vérifiez puis enregistrez');
    }

    public function save(AdjustStock $stock): void
    {
        $this->authorize('products');

        $statuses = array_column(ProductStatus::cases(), 'value');
        $this->validate([
            'products' => ['array', 'max:'.self::MAX_PRODUCTS],
            'products.*.title' => ['required', 'string', 'max:190'],
            'products.*.status' => ['required', Rule::in($statuses)],
            'products.*.product_type' => ['nullable', 'string', 'max:120'],
            'products.*.vendor' => ['nullable', 'string', 'max:120'],
            'products.*.tags' => ['nullable', 'string', 'max:500'],
            'products.*.position' => ['nullable', 'integer', 'min:1', 'max:999999'],
            'variants' => ['array', 'max:'.self::MAX_VARIANTS],
            'variants.*.price' => Money::rule(),
            'variants.*.compare_at_price' => Money::rule(true),
            'variants.*.cost' => Money::rule(true),
            'variants.*.sku' => ['nullable', 'string', 'max:80'],
            'variants.*.barcode' => ['nullable', 'string', 'max:80'],
            'variants.*.stock' => ['required', 'integer', 'min:-99999', 'max:999999'],
            'variants.*.weight_grams' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'variants.*.track_inventory' => ['boolean'],
            'variants.*.continue_selling' => ['boolean'],
        ], [], [
            'products.*.title' => 'titre', 'variants.*.price' => 'prix', 'variants.*.compare_at_price' => 'prix barré',
            'variants.*.cost' => 'coût', 'variants.*.stock' => 'stock', 'variants.*.weight_grams' => 'poids',
        ]);

        $productIds = collect(array_keys($this->products))->map(fn ($k) => (int) substr($k, 1))->intersect($this->productIds)->all();
        $variantIds = collect(array_keys($this->variants))->map(fn ($k) => (int) substr($k, 1))->all();

        // SKUs must stay unique (in the sheet and in the shop).
        $skus = collect($this->variants)->map(fn ($r) => trim((string) $r['sku']))->filter();
        if ($skus->count() !== $skus->unique()->count()) {
            throw ValidationException::withMessages(['sheet' => 'Deux variantes ont le même SKU.']);
        }
        $taken = ProductVariant::query()->whereIn('sku', $skus->values())->whereNotIn('id', $variantIds)->value('sku');
        if ($taken) {
            throw ValidationException::withMessages(['sheet' => 'Le SKU « '.$taken.' » est déjà utilisé par un autre produit.']);
        }

        $changed = ['products' => 0, 'variants' => 0];
        DB::transaction(function () use ($productIds, $variantIds, $stock, &$changed) {
            foreach (Product::query()->whereIn('id', $productIds)->orderBy('id')->lockForUpdate()->get() as $product) {
                $row = $this->products['p'.$product->id];
                $status = ProductStatus::from($row['status']);
                $product->fill([
                    'title' => trim($row['title']),
                    'status' => $status,
                    'product_type' => trim((string) $row['product_type']) ?: null,
                    'vendor' => trim((string) $row['vendor']) ?: null,
                    'position' => trim((string) ($row['position'] ?? '')) !== '' ? (int) $row['position'] : null,
                    'tags' => collect(explode(',', (string) $row['tags']))->map(fn ($t) => Str::limit(trim($t), 40, ''))->filter()->unique()->take(30)->values()->all() ?: null,
                ]);
                if ($product->isDirty('status')) {
                    $product->published_at = $status === ProductStatus::Active ? ($product->published_at ?? now()) : null;
                }
                if ($product->isDirty()) {
                    $product->save();
                    $changed['products']++;
                }
            }

            $variants = ProductVariant::query()->whereIn('id', $variantIds)->whereIn('product_id', $this->productIds)
                ->orderBy('id')->lockForUpdate()->get();
            foreach ($variants as $variant) {
                $row = $this->variants['v'.$variant->id];
                $before = ['price' => $variant->price, 'compare_at_price' => $variant->compare_at_price];
                $variant->fill([
                    'price' => Money::toCents((string) $row['price']),
                    'compare_at_price' => ($row['compare_at_price'] ?? '') !== '' ? Money::toCents((string) $row['compare_at_price']) : null,
                    'cost' => ($row['cost'] ?? '') !== '' ? Money::toCents((string) $row['cost']) : null,
                    'sku' => trim((string) $row['sku']) ?: null,
                    'barcode' => trim((string) $row['barcode']) ?: null,
                    'weight_grams' => ($row['weight_grams'] ?? '') !== '' ? (int) $row['weight_grams'] : null,
                    'track_inventory' => (bool) $row['track_inventory'],
                    'continue_selling' => (bool) $row['continue_selling'],
                ]);
                $dirty = $variant->isDirty();
                if ($dirty) {
                    $variant->save();
                    if ($before['price'] !== $variant->price || $before['compare_at_price'] !== $variant->compare_at_price) {
                        ActivityLog::record('variant.price_changed', $variant, [
                            'before' => $before,
                            'after' => ['price' => $variant->price, 'compare_at_price' => $variant->compare_at_price],
                        ]);
                    }
                }
                if ((int) $row['stock'] !== $variant->stock) {
                    $stock->set($variant, (int) $row['stock']);
                    $dirty = true;
                }
                $changed['variants'] += (int) $dirty;
            }
        }, 3);

        if ($changed['products'] + $changed['variants'] > 0) {
            ActivityLog::record('product.bulk_edited', null, ['ids' => $productIds, ...$changed]);
        }
        $this->load();

        $this->dispatch('toast', message: $changed['products'] + $changed['variants'] > 0
            ? $changed['products'].' produit(s) et '.$changed['variants'].' variante(s) mis à jour'
            : 'Aucune modification');
    }

    public function render(): View
    {
        $products = Product::query()->with(['featuredImage', 'variants' => fn ($q) => $q->orderBy('position')->select(['id', 'product_id', 'option1', 'option2', 'option3', 'position'])])
            ->whereIn('id', $this->productIds)->orderBy('title')->get();

        return view('livewire.admin.products.bulk-editor', ['rows' => $products]);
    }
}
