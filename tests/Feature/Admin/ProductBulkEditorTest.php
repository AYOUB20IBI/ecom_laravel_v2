<?php

use App\Livewire\Admin\Products\BulkEditor;
use App\Models\ActivityLog;
use App\Models\InventoryMovement;
use App\Models\Product;
use Livewire\Livewire;

function bulkProducts(): array
{
    $tea = Product::factory()->withVariant(4500)->create(['title' => 'Thé vert', 'status' => 'draft']);
    $teaVariant = $tea->variants()->first();
    $teaVariant->forceFill(['sku' => 'THE-1', 'stock' => 10, 'track_inventory' => true])->save();

    $soap = Product::factory()->withVariant(3000)->create(['title' => 'Savon noir']);
    $soapVariant = $soap->variants()->first();
    $soapVariant->forceFill(['sku' => 'SAV-1', 'stock' => 4, 'track_inventory' => true])->save();

    return [$tea, $teaVariant, $soap, $soapVariant];
}

test('the editor saves only changed cells, in cents, with stock movements and logs', function () {
    [$tea, $teaVariant, $soap, $soapVariant] = bulkProducts();

    $this->actingAs(staff(['products']))
        ->get(route('admin.products.bulk-edit', ['ids' => $tea->id.','.$soap->id]))
        ->assertOk()->assertSee('Thé vert')->assertSee('Savon noir');

    Livewire::actingAs(staff(['products']))
        ->withQueryParams(['ids' => $tea->id.','.$soap->id])
        ->test(BulkEditor::class)
        ->set("products.p{$tea->id}.status", 'active')
        ->set("products.p{$tea->id}.tags", 'bio, maroc')
        ->set("variants.v{$teaVariant->id}.price", '49,90')
        ->set("variants.v{$teaVariant->id}.compare_at_price", '60')
        ->set("variants.v{$soapVariant->id}.stock", '12')
        ->call('save')
        ->assertHasNoErrors();

    $tea->refresh();
    expect($tea->status->value)->toBe('active')
        ->and($tea->published_at)->not->toBeNull()
        ->and($tea->tags)->toBe(['bio', 'maroc'])
        ->and($teaVariant->fresh()->price)->toBe(4990)
        ->and($teaVariant->fresh()->compare_at_price)->toBe(6000)
        ->and($soapVariant->fresh()->stock)->toBe(12)
        ->and($soapVariant->fresh()->price)->toBe(3000)
        ->and(InventoryMovement::where('variant_id', $soapVariant->id)->sum('change'))->toEqual(8)
        ->and(ActivityLog::where('action', 'variant.price_changed')->count())->toBe(1)
        ->and(ActivityLog::where('action', 'product.bulk_edited')->count())->toBe(1);
});

test('price adjustment by percentage, invalid cells and duplicate SKUs are refused', function () {
    [$tea, $teaVariant, $soap, $soapVariant] = bulkProducts();
    $editor = Livewire::actingAs(staff(['products']))->withQueryParams(['ids' => $tea->id.','.$soap->id])->test(BulkEditor::class);

    $editor->set('adjustMode', 'percent_up')->set('adjustValue', '10')->call('adjustPrices')
        ->assertSet("variants.v{$teaVariant->id}.price", '49.50')
        ->assertSet("variants.v{$soapVariant->id}.price", '33.00');
    expect($teaVariant->fresh()->price)->toBe(4500); // not saved yet

    $editor->set("variants.v{$teaVariant->id}.price", 'abc')->call('save')->assertHasErrors("variants.v{$teaVariant->id}.price");

    $editor->set("variants.v{$teaVariant->id}.price", '45')
        ->set("variants.v{$soapVariant->id}.sku", 'THE-1')
        ->call('save')->assertHasErrors('sheet');

    expect($soapVariant->fresh()->sku)->toBe('SAV-1')->and($soapVariant->fresh()->price)->toBe(3000);
});

test('rows of products that were not opened are ignored, and the products permission is required', function () {
    [$tea, $teaVariant, $soap, $soapVariant] = bulkProducts();

    Livewire::actingAs(staff(['products']))->withQueryParams(['ids' => (string) $tea->id])->test(BulkEditor::class)
        ->set("variants.v{$soapVariant->id}", ['price' => '1', 'compare_at_price' => '', 'cost' => '', 'sku' => 'X', 'barcode' => '', 'stock' => '999', 'weight_grams' => '', 'track_inventory' => true, 'continue_selling' => false])
        ->set("products.p{$soap->id}", ['title' => 'Piraté', 'status' => 'active', 'product_type' => '', 'vendor' => '', 'tags' => ''])
        ->call('save')->assertHasNoErrors();

    expect($soap->fresh()->title)->toBe('Savon noir')->and($soapVariant->fresh()->price)->toBe(3000)->and($soapVariant->fresh()->stock)->toBe(4);

    $this->actingAs(staff(['orders']))->get(route('admin.products.bulk-edit', ['ids' => $tea->id]))->assertForbidden();
});
