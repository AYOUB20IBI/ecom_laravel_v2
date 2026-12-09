<?php

namespace Database\Seeders;

use App\Models\Menu;
use Illuminate\Database\Seeder;

class MenusSeeder extends Seeder
{
    public function run(): void
    {
        Menu::firstOrCreate(['handle' => 'main-menu'], [
            'title' => 'Menu principal',
            'items' => [
                ['label' => 'Accueil', 'type' => 'home', 'ref' => null, 'url' => null, 'children' => []],
                ['label' => 'Boutique', 'type' => 'url', 'ref' => null, 'url' => '/collections/all', 'children' => []],
            ],
        ]);

        Menu::firstOrCreate(['handle' => 'footer'], [
            'title' => 'Pied de page',
            'items' => [
                ['label' => 'Recherche', 'type' => 'search', 'ref' => null, 'url' => null, 'children' => []],
            ],
        ]);
    }
}
