<?php

use App\Livewire\Admin\Metafields\Editor;
use App\Livewire\Admin\Products\Form as ProductForm;
use App\Livewire\Admin\Settings\Metafields\Definitions;
use App\Livewire\Admin\Settings\Metafields\Index;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Metafield;
use App\Models\MetafieldDefinition;
use App\Models\Product;
use Livewire\Livewire;

function definition(string $owner, string $type, array $extra = []): MetafieldDefinition
{
    static $i = 0;
    $i++;

    return MetafieldDefinition::create(array_merge(['owner_type' => $owner, 'name' => "Champ {$i}", 'namespace' => 'custom', 'key' => "champ_{$i}", 'type' => $type, 'position' => $i], $extra));
}

test('the champs méta settings list every resource type with its count', function () {
    definition('product', 'single_line_text');

    Livewire::actingAs(staff(['settings']))->test(Index::class)
        ->assertSee('Produits')->assertSee('Variantes')->assertSee('Clients')->assertSee('Articles de blog');

    $this->actingAs(staff(['products']))->get(route('admin.settings.metafields.index'))->assertForbidden();
    $this->actingAs(staff(['settings']))->get(route('admin.settings.metafields.definitions', 'nope'))->assertNotFound();
});

test('a definition is created with an automatic namespace and key', function () {
    Livewire::actingAs(staff(['settings']))->test(Definitions::class, ['ownerType' => 'product'])
        ->call('create')
        ->set('name', 'Matière principale')
        ->assertSet('handle', 'custom.matiere_principale')
        ->set('type', 'single_line_text')
        ->set('choices', "Coton\nLin\n\nCoton")
        ->call('save')
        ->assertHasNoErrors();

    $definition = MetafieldDefinition::firstOrFail();
    expect($definition->handle())->toBe('custom.matiere_principale')
        ->and($definition->choices())->toBe(['Coton', 'Lin'])
        ->and(ActivityLog::where('action', 'metafield_definition.created')->exists())->toBeTrue();

    // Same handle on the same resource is refused, the type stays locked on edit
    Livewire::actingAs(staff(['settings']))->test(Definitions::class, ['ownerType' => 'product'])
        ->call('create')->set('name', 'Autre')->set('handle', 'custom.matiere_principale')->call('save')
        ->assertHasErrors('handle');

    Livewire::actingAs(staff(['settings']))->test(Definitions::class, ['ownerType' => 'product'])
        ->call('edit', $definition->id)->set('type', 'integer')->set('name', 'Matière')->call('save')->assertHasNoErrors();
    expect($definition->fresh()->type)->toBe('single_line_text')->and($definition->fresh()->name)->toBe('Matière');
});

test('deleting a definition removes its values', function () {
    $definition = definition('product', 'single_line_text');
    $product = Product::factory()->withVariant(1000)->create();
    Metafield::create(['definition_id' => $definition->id, 'owner_type' => 'product', 'owner_id' => $product->id, 'value' => 'x']);

    Livewire::actingAs(staff(['settings']))->test(Definitions::class, ['ownerType' => 'product'])
        ->call('confirmDelete', $definition->id)->call('delete');

    expect(MetafieldDefinition::count())->toBe(0)->and(Metafield::count())->toBe(0);
});

test('the editor validates and stores values by type', function () {
    $product = Product::factory()->withVariant(1000)->create();
    $text = definition('product', 'single_line_text', ['validations' => ['choices' => ['Coton', 'Lin']]]);
    $number = definition('product', 'integer', ['validations' => ['min' => 1, 'max' => 10]]);
    $decimal = definition('product', 'decimal');
    $color = definition('product', 'color');
    $bool = definition('product', 'boolean');
    $date = definition('product', 'date');

    Livewire::actingAs(staff(['products']))->test(Editor::class, ['ownerType' => 'product', 'ownerId' => $product->id])
        ->set("values.{$text->id}", 'Soie')
        ->set("values.{$number->id}", '42')
        ->set("values.{$color->id}", 'red')
        ->call('save')
        ->assertHasErrors(["values.{$text->id}", "values.{$number->id}", "values.{$color->id}"])
        ->set("values.{$text->id}", 'Lin')
        ->set("values.{$number->id}", '7')
        ->set("values.{$decimal->id}", '4,50')
        ->set("values.{$color->id}", '#c0392b')
        ->set("values.{$bool->id}", 'true')
        ->set("values.{$date->id}", '2026-12-24')
        ->call('save')
        ->assertHasNoErrors();

    expect($product->metafield('custom.'.$text->key))->toBe('Lin')
        ->and($product->metafield('custom.'.$number->key))->toBe('7')
        ->and($product->metafield('custom.'.$decimal->key))->toBe('4.5')
        ->and($product->metafield('custom.'.$color->key))->toBe('#C0392B')
        ->and(ActivityLog::where('action', 'metafields.updated')->exists())->toBeTrue();

    // Emptying a field removes the value
    Livewire::actingAs(staff(['products']))->test(Editor::class, ['ownerType' => 'product', 'ownerId' => $product->id])
        ->set("values.{$text->id}", '')->call('save')->assertHasNoErrors();
    expect($product->metafield('custom.'.$text->key))->toBeNull();
});

test('the editor uses the permission of the resource', function () {
    $customer = Customer::create(['first_name' => 'Salma', 'last_name' => 'Idrissi', 'email' => 'salma@example.com']);
    definition('customer', 'single_line_text');

    Livewire::actingAs(staff(['products']))->test(Editor::class, ['ownerType' => 'customer', 'ownerId' => $customer->id])->assertForbidden();
    Livewire::actingAs(staff(['customers']))->test(Editor::class, ['ownerType' => 'customer', 'ownerId' => $customer->id])->assertOk();
    Livewire::actingAs(staff(['customers']))->test(Editor::class, ['ownerType' => 'customer', 'ownerId' => 999999])->assertNotFound();
});

test('removed variants lose their champs méta', function () {
    $definition = definition('variant', 'single_line_text');

    $component = Livewire::actingAs(staff(['products']))->test(ProductForm::class)
        ->set('title', 'Sac')->call('addOption')->call('addOptionValue', 0, 'Petit, Grand')->call('save');
    $product = Product::where('title', 'Sac')->firstOrFail();
    $big = $product->variants()->where('option1', 'Grand')->firstOrFail();
    Metafield::create(['definition_id' => $definition->id, 'owner_type' => 'variant', 'owner_id' => $big->id, 'value' => 'x']);

    Livewire::actingAs(staff(['products']))->test(ProductForm::class, ['product' => $product])
        ->call('removeOptionValue', 0, 1)->call('save')->assertHasNoErrors();

    expect(Metafield::count())->toBe(0);
});

test('the product page shows the champs méta card', function () {
    $product = Product::factory()->withVariant(1000)->create();
    definition('product', 'url', ['name' => 'Guide des tailles']);

    $this->actingAs(staff(['products']))->get(route('admin.products.edit', $product))
        ->assertOk()->assertSee('Champs méta')->assertSee('Guide des tailles');
});
