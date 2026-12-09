<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Entrée de métaobjet. `values` = {field key => string}. */
class Metaobject extends Model
{
    protected $fillable = ['definition_id', 'handle', 'display_name', 'values'];

    protected function casts(): array
    {
        return ['values' => 'array'];
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(MetaobjectDefinition::class, 'definition_id');
    }

    public function displayName(): string
    {
        return $this->display_name ?: $this->handle;
    }

    public function value(string $key): ?string
    {
        return $this->values[$key] ?? null;
    }

    /**
     * Select options for metaobject references: definition id => [entry id => name].
     *
     * @param  array<int|null>  $definitionIds
     */
    public static function optionsFor(array $definitionIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $definitionIds))));
        if (! $ids) {
            return [];
        }

        return self::query()->whereIn('definition_id', $ids)->orderBy('display_name')->orderBy('handle')->limit(1000)
            ->get(['id', 'definition_id', 'handle', 'display_name'])
            ->groupBy('definition_id')
            ->map(fn ($entries) => $entries->mapWithKeys(fn ($e) => [$e->id => $e->displayName()])->all())
            ->all();
    }

    /** Empty the champs méta pointing to these entries (called before deleting them). */
    public static function forgetReferences(array $ids): void
    {
        if (! $ids) {
            return;
        }

        $definitionIds = MetafieldDefinition::query()->where('type', 'metaobject')->pluck('id');
        Metafield::query()->whereIn('definition_id', $definitionIds)->whereIn('value', array_map('strval', $ids))->delete();
    }
}
