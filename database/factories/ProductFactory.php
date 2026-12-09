<?php

namespace Database\Factories;

use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        $title = ucfirst(fake()->unique()->words(3, true));

        return [
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(4)),
            'description' => '<p>'.fake()->sentence(12).'</p>',
            'status' => ProductStatus::Active,
            'vendor' => fake()->company(),
            'product_type' => fake()->randomElement(['T-shirt', 'Pantalon', 'Accessoire']),
            'tags' => [],
            'published_at' => now(),
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => ['status' => ProductStatus::Draft]);
    }

    /** One default variant with the given price (cents) and stock. */
    public function withVariant(int $price = 10000, int $stock = 10): static
    {
        return $this->afterCreating(function (Product $product) use ($price, $stock) {
            $variant = ProductVariant::factory()->for($product)->create(['price' => $price]);
            $variant->forceFill(['stock' => $stock])->save();
        });
    }
}
