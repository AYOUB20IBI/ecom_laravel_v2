<?php

use App\Livewire\Admin\Discounts\Form;
use App\Models\Collection;
use App\Models\Discount;
use App\Models\DraftOrder;
use App\Models\Product;
use App\Models\Setting;
use Livewire\Livewire;

function discountLine(?int $productId, int $price, int $quantity): array
{
    return ['product_id' => $productId, 'price' => $price, 'quantity' => $quantity];
}

test('a targeted percentage applies only to the products of the collection', function () {
    $collection = Collection::create(['title' => 'Thés', 'slug' => 'thes']);
    $tea = Product::factory()->withVariant(5000)->create(['title' => 'Thé']);
    $soap = Product::factory()->withVariant(3000)->create(['title' => 'Savon']);
    $collection->products()->attach($tea->id, ['position' => 1]);

    $discount = Discount::create(['code' => 'THE20', 'type' => 'percentage', 'value' => 2000, 'applies_to' => 'collections', 'target_ids' => [$collection->id]]);

    expect($discount->amountForLines([discountLine($tea->id, 5000, 2), discountLine($soap->id, 3000, 1)]))->toBe(2000) // 20 % of 100 MAD
        ->and($discount->amountForLines([discountLine($soap->id, 3000, 3)]))->toBe(0);

    $fixed = Discount::create(['code' => 'SAVON', 'type' => 'fixed', 'value' => 5000, 'applies_to' => 'products', 'target_ids' => [$soap->id]]);
    expect($fixed->amountForLines([discountLine($tea->id, 5000, 1), discountLine($soap->id, 3000, 1)]))->toBe(3000); // capped to the eligible items
});

test('buy X get Y discounts the cheapest units, with a limit per order', function () {
    $bxgy = Discount::create(['code' => '2PLUS1', 'type' => 'buy_x_get_y', 'value' => 10000, 'buy_quantity' => 2, 'get_quantity' => 1, 'get_applies_to' => 'same']);

    // 5 units: one application (3 units), the cheapest is free.
    expect($bxgy->amountForLines([discountLine(1, 10000, 3), discountLine(2, 4000, 2)]))->toBe(4000)
        ->and($bxgy->amountForLines([discountLine(1, 10000, 6)]))->toBe(20000) // 2 applications
        ->and($bxgy->amountForLines([discountLine(1, 10000, 2)]))->toBe(0);

    $bxgy->update(['max_uses_per_order' => 1]);
    expect($bxgy->fresh()->amountForLines([discountLine(1, 10000, 6)]))->toBe(10000);

    // Buy 1 caftan, get the babouches at −50 %.
    $cross = Discount::create(['code' => 'CROSS', 'type' => 'buy_x_get_y', 'value' => 5000, 'buy_quantity' => 1, 'get_quantity' => 1,
        'applies_to' => 'products', 'target_ids' => [1], 'get_applies_to' => 'products', 'get_target_ids' => [2]]);
    expect($cross->amountForLines([discountLine(1, 60000, 1), discountLine(2, 20000, 2)]))->toBe(10000)
        ->and($cross->amountForLines([discountLine(2, 20000, 2)]))->toBe(0);
});

test('the best automatic discount applies to a draft order without code, and minimum quantity is checked', function () {
    Setting::put('taxes', ['rate' => 0, 'prices_include_tax' => true]);
    $variant = Product::factory()->withVariant(10000)->create()->variants()->first();

    Discount::create(['method' => 'automatic', 'title' => 'Soldes 10 %', 'type' => 'percentage', 'value' => 1000]);
    Discount::create(['method' => 'automatic', 'title' => 'Pack 3+', 'type' => 'percentage', 'value' => 2500, 'minimum_quantity' => 3]);
    Discount::create(['method' => 'automatic', 'title' => 'Ancienne', 'type' => 'percentage', 'value' => 9000, 'is_active' => false]);

    $two = (new DraftOrder(['items' => [['variant_id' => $variant->id, 'quantity' => 2]]]))->totals();
    expect($two['discount_code'])->toBe('Soldes 10 %')->and($two['discount_total'])->toBe(2000);

    $three = (new DraftOrder(['items' => [['variant_id' => $variant->id, 'quantity' => 3]]]))->totals();
    expect($three['discount_code'])->toBe('Pack 3+')->and($three['discount_total'])->toBe(7500);
});

test('the form creates an automatic buy X get Y discount and validates targets', function () {
    $product = Product::factory()->withVariant(10000)->create();

    Livewire::actingAs(staff(['discounts']))->withQueryParams(['type' => 'buy_x_get_y', 'method' => 'automatic'])->test(Form::class)
        ->assertSet('type', 'buy_x_get_y')
        ->assertSet('method', 'automatic')
        ->set('title', 'Achetez 2, le 3e offert')
        ->set('appliesTo', 'products')
        ->call('save')
        ->assertHasErrors(['targetIds'])
        ->set('targetIds', [(string) $product->id])
        ->set('buyQuantity', '2')->set('getQuantity', '1')
        ->call('save')
        ->assertHasNoErrors();

    $discount = Discount::sole();
    expect($discount->code)->toBeNull()
        ->and($discount->isAutomatic())->toBeTrue()
        ->and($discount->value)->toBe(10000)
        ->and($discount->target_ids)->toBe([$product->id])
        ->and($discount->summary())->toBe('Achetez 2, obtenez 1 offert(s)');

    Livewire::actingAs(staff(['discounts']))->test(Form::class)
        ->set('code', 'promo')->set('value', '15')->set('appliesTo', 'collections')->set('targetIds', ['999'])
        ->call('save')->assertHasErrors(['targetIds.0']);
});
