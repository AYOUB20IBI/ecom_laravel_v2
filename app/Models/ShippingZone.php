<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShippingZone extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'countries', 'cities'];

    protected function casts(): array
    {
        return ['countries' => 'array', 'cities' => 'array'];
    }

    public function rates(): HasMany
    {
        return $this->hasMany(ShippingRate::class, 'zone_id')->orderBy('price');
    }

    public function covers(string $country, ?string $city = null): bool
    {
        if (! in_array(strtoupper($country), $this->countries ?? [], true)) {
            return false;
        }

        if (empty($this->cities) || $city === null) {
            return true;
        }

        return in_array(mb_strtolower(trim($city)), array_map('mb_strtolower', $this->cities), true);
    }
}
