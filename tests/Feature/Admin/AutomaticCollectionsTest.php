<?php

use App\Livewire\Admin\Collections\Form;
use App\Models\Collection;
use App\Models\Product;
use App\Support\CollectionRules;
use Livewire\Livewire;

test('an automatic collection keeps the products that match its conditions', function () {
    $summer = Product::factory()->withVariant(15000)->create(['title' => 'Kimono été', 'tags' => ['ete']]);
    $cheapSummer = Product::factory()->withVariant(5000)->create(['title' => 'Foulard été', 'tags' => ['ete']]);
    Product::factory()->withVariant(15000)->create(['title' => 'Manteau', 'tags' => ['hiver']]);

    Livewire::actingAs(staff(['products']))->test(Form::class)
        ->set('title', 'Été premium')
        ->set('type', 'automatic')
        ->set('conditions', [
            ['field' => 'tag', 'operator' => 'equals', 'value' => 'ete'],
            ['field' => 'price', 'operator' => 'greater_than', 'value' => '100'],
        ])
        ->assertSee('1 produit(s) remplissent les conditions')
        ->call('save')
        ->assertHasNoErrors();

    $collection = Collection::sole();
    expect($collection->isAutomatic())->toBeTrue()
        ->and($collection->rules[1]['value'])->toBe(10000)
        ->and($collection->products()->pluck('products.id')->all())->toBe([$summer->id]);

    // A product change moves it in or out automatically.
    $cheapSummer->variants()->first()->update(['price' => 20000]);
    expect($collection->products()->pluck('products.id')->sort()->values()->all())->toBe(collect([$summer->id, $cheapSummer->id])->sort()->values()->all());

    $summer->update(['tags' => ['hiver']]);
    expect($collection->products()->pluck('products.id')->all())->toBe([$cheapSummer->id]);

    $new = Product::factory()->withVariant(30000)->create(['tags' => ['ete']]);
    expect($collection->products()->pluck('products.id')->all())->toContain($new->id);
});

test('"any condition" matches products meeting at least one rule', function () {
    $a = Product::factory()->withVariant()->create(['vendor' => 'Atelier Fès', 'tags' => []]);
    $b = Product::factory()->withVariant()->create(['vendor' => 'Autre', 'product_type' => 'Caftan', 'tags' => []]);
    Product::factory()->withVariant()->create(['vendor' => 'Autre', 'product_type' => 'Babouche', 'tags' => []]);

    $collection = Collection::create(['title' => 'Mix', 'slug' => 'mix', 'type' => 'automatic', 'rules_match_all' => false, 'rules' => [
        ['field' => 'vendor', 'operator' => 'contains', 'value' => 'Fès'],
        ['field' => 'product_type', 'operator' => 'equals', 'value' => 'Caftan'],
    ]]);
    CollectionRules::sync($collection);

    expect($collection->products()->pluck('products.id')->sort()->values()->all())->toBe(collect([$a->id, $b->id])->sort()->values()->all());
});

test('conditions are validated and an operator must fit its field', function () {
    Livewire::actingAs(staff(['products']))->test(Form::class)
        ->set('title', 'Mauvaise')
        ->set('type', 'automatic')
        ->set('conditions', [
            ['field' => 'price', 'operator' => 'contains', 'value' => 'abc'],
            ['field' => 'nope', 'operator' => 'equals', 'value' => 'x'],
        ])
        ->call('save')
        ->assertHasErrors(['conditions.1.field']);

    Livewire::actingAs(staff(['products']))->test(Form::class)
        ->set('title', 'Mauvaise')
        ->set('type', 'automatic')
        ->set('conditions', [['field' => 'price', 'operator' => 'contains', 'value' => 'abc']])
        ->call('save')
        ->assertHasErrors(['conditions.0.operator', 'conditions.0.value']);

    expect(Collection::count())->toBe(0);
});

test('stock rules use the total stock of tracked variants', function () {
    $out = Product::factory()->withVariant(1000, 0)->create(['tags' => []]);
    Product::factory()->withVariant(1000, 8)->create(['tags' => []]);

    $collection = Collection::create(['title' => 'Ruptures', 'slug' => 'ruptures', 'type' => 'automatic', 'rules' => [
        ['field' => 'stock', 'operator' => 'less_than', 'value' => 1],
    ]]);
    CollectionRules::sync($collection);

    expect($collection->products()->pluck('products.id')->all())->toBe([$out->id]);
});
