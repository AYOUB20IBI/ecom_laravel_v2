<?php

namespace Database\Factories;

use App\Models\Collection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Collection> */
class CollectionFactory extends Factory
{
    public function definition(): array
    {
        $title = ucfirst(fake()->unique()->words(2, true));

        return ['title' => $title, 'slug' => Str::slug($title), 'sort_order' => 'manual', 'is_published' => true];
    }
}
