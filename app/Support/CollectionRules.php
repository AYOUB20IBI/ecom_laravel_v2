<?php

namespace App\Support;

use App\Models\Collection;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Collections automatiques (b7al Shopify): products that match the conditions are kept in
 * `collection_product`, so the storefront and filters read one table for both kinds.
 */
class CollectionRules
{
    /** field => [label, kind] */
    public const FIELDS = [
        'title' => ['Titre du produit', 'text'],
        'product_type' => ['Type de produit', 'text'],
        'vendor' => ['Fournisseur', 'text'],
        'tag' => ['Tag', 'tag'],
        'price' => ['Prix', 'money'],
        'compare_at_price' => ['Prix barré', 'money'],
        'stock' => ['Stock total', 'number'],
    ];

    public const OPERATORS = [
        'equals' => 'est égal à',
        'not_equals' => 'n\'est pas égal à',
        'contains' => 'contient',
        'not_contains' => 'ne contient pas',
        'starts_with' => 'commence par',
        'ends_with' => 'se termine par',
        'greater_than' => 'est supérieur à',
        'less_than' => 'est inférieur à',
    ];

    public const OPERATORS_BY_KIND = [
        'text' => ['equals', 'not_equals', 'contains', 'not_contains', 'starts_with', 'ends_with'],
        'tag' => ['equals', 'not_equals'],
        'money' => ['equals', 'greater_than', 'less_than'],
        'number' => ['equals', 'greater_than', 'less_than'],
    ];

    public const MAX_RULES = 20;

    public static function kind(string $field): string
    {
        return self::FIELDS[$field][1] ?? 'text';
    }

    /** @return array<string, string> */
    public static function operatorsFor(string $field): array
    {
        return array_intersect_key(self::OPERATORS, array_flip(self::OPERATORS_BY_KIND[self::kind($field)]));
    }

    /** Human summary: « Tag est égal à été ». */
    public static function describe(array $rule): string
    {
        $value = self::kind($rule['field']) === 'money' ? Money::format((int) $rule['value']) : $rule['value'];

        return (self::FIELDS[$rule['field']][0] ?? $rule['field']).' '.(self::OPERATORS[$rule['operator']] ?? '').' '.$value;
    }

    /** Restrict a product query to the rules. */
    public static function apply(Builder $query, array $rules, bool $matchAll = true): Builder
    {
        if ($rules === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($rules, $matchAll) {
            foreach ($rules as $rule) {
                $method = $matchAll ? 'where' : 'orWhere';
                $q->{$method}(fn (Builder $w) => self::condition($w, $rule));
            }
        });
    }

    private static function condition(Builder $q, array $rule): void
    {
        $field = $rule['field'];
        $op = $rule['operator'];
        $value = $rule['value'];
        $like = fn (string $v) => str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $v);

        switch (self::kind($field)) {
            case 'text':
                $column = 'products.'.$field;
                match ($op) {
                    'equals' => $q->where($column, $value),
                    'not_equals' => $q->where(fn ($w) => $w->where($column, '!=', $value)->orWhereNull($column)),
                    'contains' => $q->where($column, 'like', '%'.$like($value).'%'),
                    'not_contains' => $q->where(fn ($w) => $w->where($column, 'not like', '%'.$like($value).'%')->orWhereNull($column)),
                    'starts_with' => $q->where($column, 'like', $like($value).'%'),
                    'ends_with' => $q->where($column, 'like', '%'.$like($value)),
                    default => $q->whereRaw('1 = 0'),
                };
                break;

            case 'tag':
                $op === 'not_equals'
                    ? $q->where(fn ($w) => $w->whereNull('products.tags')->orWhereJsonDoesntContain('products.tags', $value))
                    : $q->whereJsonContains('products.tags', $value);
                break;

            case 'money':
                $sql = ['equals' => '=', 'greater_than' => '>', 'less_than' => '<'][$op] ?? '=';
                $q->whereHas('variants', fn ($v) => $v->where($field, $sql, Money::toDecimal((int) $value)));
                break;

            case 'number': // stock total of tracked variants
                $sql = ['equals' => '=', 'greater_than' => '>', 'less_than' => '<'][$op] ?? '=';
                $q->whereRaw('(select coalesce(sum(stock), 0) from product_variants where product_variants.product_id = products.id and track_inventory = 1) '.$sql.' ?', [(int) $value]);
                break;
        }
    }

    /** Matching product ids, newest first. */
    public static function matchingIds(Collection $collection): array
    {
        return self::apply(Product::query(), $collection->rules ?? [], $collection->rules_match_all)
            ->latest('products.id')->pluck('products.id')->all();
    }

    /** Recompute the whole membership of an automatic collection. */
    public static function sync(Collection $collection): void
    {
        if (! $collection->isAutomatic()) {
            return;
        }

        $sync = [];
        foreach (self::matchingIds($collection) as $position => $id) {
            $sync[$id] = ['position' => $position + 1];
        }

        DB::transaction(fn () => $collection->products()->sync($sync));
    }

    /** Add / remove one product in every automatic collection (after a product or variant change). */
    public static function syncProduct(int $productId): void
    {
        // Loaded once per request (container instance, reset by flush()).
        if (! app()->bound('collection-rules.automatic')) {
            app()->instance('collection-rules.automatic', Collection::query()->where('type', 'automatic')->get(['id', 'type', 'rules', 'rules_match_all']));
        }

        foreach (app('collection-rules.automatic') as $collection) {
            $matches = self::apply(Product::query()->whereKey($productId), $collection->rules ?? [], $collection->rules_match_all)->exists();
            $present = DB::table('collection_product')->where('collection_id', $collection->id)->where('product_id', $productId)->exists();

            if ($matches && ! $present) {
                $max = (int) DB::table('collection_product')->where('collection_id', $collection->id)->max('position');
                $collection->products()->attach($productId, ['position' => $max + 1]);
            } elseif (! $matches && $present) {
                $collection->products()->detach($productId);
            }
        }
    }

    /** Called from model events: sync once per request, after the surrounding transaction commits. */
    public static function queue(int $productId): void
    {
        $pending = app()->bound('collection-rules.pending') ? app('collection-rules.pending') : [];
        if (isset($pending[$productId])) {
            return;
        }
        $pending[$productId] = true;
        app()->instance('collection-rules.pending', $pending);

        DB::afterCommit(function () use ($productId) {
            $pending = app()->bound('collection-rules.pending') ? app('collection-rules.pending') : [];
            unset($pending[$productId]);
            app()->instance('collection-rules.pending', $pending);
            self::syncProduct($productId);
        });
    }

    /** Forget the in-memory list (a collection changed). */
    public static function flush(): void
    {
        app()->forgetInstance('collection-rules.automatic');
    }
}
