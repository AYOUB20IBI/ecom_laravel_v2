<?php

namespace App\Jobs;

use App\Enums\CollectionSort;
use App\Models\Collection;
use App\Models\Product;
use App\Support\CollectionRules;
use App\Support\Html;
use App\Support\Money;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * CSV import of collections (queue). One row per collection, matched by `handle` (slug).
 * Manual collections list product handles; automatic ones carry their conditions.
 */
class ImportCollections extends CsvImport
{
    public const COLUMNS = [
        'handle', 'title', 'description', 'type', 'sort_order', 'published',
        'seo_title', 'seo_description', 'conditions_match', 'conditions', 'products',
    ];

    private const MAX_PRODUCTS = 1000;

    public static function taskType(): string
    {
        return 'collections.import';
    }

    public static function label(): string
    {
        return 'Import des collections';
    }

    protected function logAction(): string
    {
        return 'collection.imported';
    }

    protected function importItem(string $handle, array $rows): bool
    {
        $row = $rows[0];
        $collection = Collection::firstOrNew(['slug' => Str::limit($handle, 190, '')]);
        $created = ! $collection->exists;

        $title = Str::limit(strip_tags($row['title'] ?? ''), 190, '');
        if ($title === '' && $created) {
            throw new InvalidArgumentException('titre manquant');
        }

        $automatic = strtolower($row['type'] ?? '') === 'automatic';
        $rules = $automatic ? $this->rules($row['conditions'] ?? '') : null;
        if ($automatic && ! $rules) {
            throw new InvalidArgumentException('conditions invalides');
        }

        $collection->fill([
            'title' => $title ?: $collection->title,
            'description' => ($row['description'] ?? '') !== '' ? Html::clean($row['description']) : $collection->description,
            'type' => $automatic ? 'automatic' : 'manual',
            'rules' => $rules,
            'rules_match_all' => strtolower($row['conditions_match'] ?? 'all') !== 'any',
            'sort_order' => CollectionSort::tryFrom(strtolower($row['sort_order'] ?? '')) ?? ($collection->sort_order ?? CollectionSort::Manual),
            'is_published' => ($row['published'] ?? '') === '' ? (bool) ($collection->is_published ?? true) : in_array(strtolower($row['published']), ['true', '1', 'oui', 'yes'], true),
            'seo_title' => self::seo($row['seo_title'] ?? null, $collection->seo_title, 70),
            'seo_description' => self::seo($row['seo_description'] ?? null, $collection->seo_description, 320),
        ])->save();

        $this->metafields()->import('collection', $collection->id, $row);

        if ($automatic) {
            CollectionRules::sync($collection);
        } elseif (($row['products'] ?? '') !== '') {
            $handles = collect(explode(',', $row['products']))->map(fn ($h) => Str::slug(trim($h)))->filter()->unique()->take(self::MAX_PRODUCTS)->values();
            $ids = Product::whereIn('slug', $handles)->pluck('id', 'slug');

            $sync = [];
            foreach ($handles as $slug) {
                if (isset($ids[$slug])) {
                    $sync[$ids[$slug]] = ['position' => count($sync) + 1];
                }
            }
            $collection->products()->sync($sync);
        }

        return $created;
    }

    /** Parse « tag|equals|été; price|greater_than|100.00 » with the same checks as the form. */
    private function rules(string $value): array
    {
        $rules = [];
        foreach (array_filter(array_map('trim', explode(';', $value))) as $part) {
            [$field, $operator, $raw] = array_pad(array_map('trim', explode('|', $part, 3)), 3, '');

            if (! array_key_exists($field, CollectionRules::FIELDS) || ! array_key_exists($operator, CollectionRules::operatorsFor($field)) || $raw === '' || mb_strlen($raw) > 120) {
                throw new InvalidArgumentException("condition invalide « {$part} »");
            }

            $rules[] = [
                'field' => $field,
                'operator' => $operator,
                'value' => match (CollectionRules::kind($field)) {
                    'money' => preg_match('/^\d{1,8}([.,]\d{1,2})?$/', $raw) ? Money::toCents($raw) : throw new InvalidArgumentException('montant invalide'),
                    'number' => preg_match('/^-?\d{1,7}$/', $raw) ? (int) $raw : throw new InvalidArgumentException('nombre invalide'),
                    default => $raw,
                },
            ];
        }

        return array_slice($rules, 0, CollectionRules::MAX_RULES);
    }
}
