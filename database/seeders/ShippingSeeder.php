<?php

namespace Database\Seeders;

use App\Models\ShippingZone;
use Illuminate\Database\Seeder;

class ShippingSeeder extends Seeder
{
    public function run(): void
    {
        if (ShippingZone::exists()) {
            return;
        }

        $zone = ShippingZone::create(['name' => 'Maroc', 'countries' => ['MA'], 'cities' => null]);
        $zone->rates()->create(['name' => 'Livraison standard', 'price' => 3000]);
        $zone->rates()->create(['name' => 'Livraison gratuite', 'price' => 0, 'min_subtotal' => 100000]);
    }
}
