<?php

namespace App\Models\Concerns;

use App\Models\Metafield;
use App\Models\MetafieldDefinition;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Champs méta attached to a resource (see MetafieldDefinition::OWNERS). */
trait HasMetafields
{
    public static function bootHasMetafields(): void
    {
        static::deleted(function ($model) {
            if (method_exists($model, 'isForceDeleting') && ! $model->isForceDeleting()) {
                return; // soft delete: keep the values
            }
            Metafield::where('owner_type', $model->metafieldOwnerType())->where('owner_id', $model->getKey())->delete();
        });
    }

    public function metafieldOwnerType(): string
    {
        return MetafieldDefinition::ownerTypeFor(static::class);
    }

    public function metafields(): HasMany
    {
        return $this->hasMany(Metafield::class, 'owner_id')->where('metafields.owner_type', $this->metafieldOwnerType());
    }

    /** Value by handle, e.g. $product->metafield('custom.matiere'). */
    public function metafield(string $handle): ?string
    {
        [$namespace, $key] = array_pad(explode('.', $handle, 2), 2, '');

        return $this->metafields()
            ->whereHas('definition', fn ($q) => $q->where('namespace', $namespace)->where('key', $key))
            ->value('value');
    }
}
