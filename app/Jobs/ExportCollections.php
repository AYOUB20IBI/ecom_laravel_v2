<?php

namespace App\Jobs;

use App\Models\Collection;
use App\Support\CollectionRules;
use App\Support\Money;

/** CSV export of collections (queue). Same columns as the import, so a file can be re-imported. */
class ExportCollections extends CsvExport
{
    public static function type(): string
    {
        return 'collections';
    }

    public static function taskType(): string
    {
        return 'collections.export';
    }

    public static function label(): string
    {
        return 'Export des collections';
    }

    protected function total(): ?int
    {
        return Collection::count();
    }

    protected function header(): array
    {
        return [...ImportCollections::COLUMNS, ...$this->metafields()->headers('collection')];
    }

    protected function rows(callable $write): void
    {
        Collection::query()->orderBy('id')->chunk(100, function ($collections) use ($write) {
            // Manual collections list their products (handles, in order).
            $collections->load(['products' => fn ($q) => $q->select('products.id', 'products.slug')]);

            $values = $this->metafields()->values('collection', $collections->pluck('id'));

            foreach ($collections as $collection) {
                $write([
                    $collection->slug,
                    $collection->title,
                    (string) $collection->description,
                    $collection->isAutomatic() ? 'automatic' : 'manual',
                    $collection->sort_order->value,
                    $collection->is_published ? 'true' : 'false',
                    (string) $collection->seo_title,
                    (string) $collection->seo_description,
                    $collection->rules_match_all ? 'all' : 'any',
                    $collection->isAutomatic() ? self::conditions($collection->rules ?? []) : '',
                    $collection->isAutomatic() ? '' : $collection->products->pluck('slug')->implode(', '),
                    ...$this->metafields()->cells('collection', $values, $collection->id),
                ]);
            }
        });
    }

    /** « tag|equals|été; price|greater_than|100.00 » */
    public static function conditions(array $rules): string
    {
        return collect($rules)->map(fn ($r) => $r['field'].'|'.$r['operator'].'|'.(CollectionRules::kind($r['field']) === 'money' ? Money::toDecimal((int) $r['value']) : $r['value']))->implode('; ');
    }
}
