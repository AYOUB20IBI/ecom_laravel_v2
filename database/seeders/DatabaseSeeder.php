<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     * The store owner is created with `php artisan admin:create`.
     */
    public function run(): void
    {
        $this->call([SettingsSeeder::class, MenusSeeder::class, ShippingSeeder::class]);
    }
}
