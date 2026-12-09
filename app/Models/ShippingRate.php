<?php

namespace App\Models;

use App\Casts\Cents;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $price cents (0 = gratuit)
 * @property int|null $min_subtotal cents
 */
class ShippingRate extends Model
{
    protected $fillable = ['zone_id', 'name', 'price', 'min_subtotal', 'max_weight_grams'];

    protected function casts(): array
    {
        return ['price' => Cents::class, 'min_subtotal' => Cents::class, 'max_weight_grams' => 'integer'];
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(ShippingZone::class, 'zone_id');
    }

    public function appliesTo(int $subtotal, int $weightGrams): bool
    {
        return ($this->min_subtotal === null || $subtotal >= $this->min_subtotal)
            && ($this->max_weight_grams === null || $weightGrams <= $this->max_weight_grams);
    }
}
