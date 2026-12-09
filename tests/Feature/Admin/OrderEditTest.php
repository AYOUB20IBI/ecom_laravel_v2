<?php

use App\Enums\FinancialStatus;
use App\Livewire\Admin\Orders\Edit;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use Livewire\Livewire;

/** Order with 2 × Caftan (640) and 1 × Babouches (220), stock tracked. */
function editableOrder(array $attributes = []): array
{
    Setting::put('taxes', ['rate' => 20, 'prices_include_tax' => true]);
    $caftan = Product::factory()->withVariant(64000)->create(['title' => 'Caftan'])->variants()->first();
    $babouches = Product::factory()->withVariant(22000)->create(['title' => 'Babouches'])->variants()->first();
    $caftan->forceFill(['stock' => 10, 'track_inventory' => true, 'continue_selling' => false])->save();
    $babouches->forceFill(['stock' => 5, 'track_inventory' => true, 'continue_selling' => false])->save();

    $order = Order::create([
        'email' => 'karim@exemple.ma', 'subtotal' => 150000, 'shipping_title' => 'Livraison standard', 'shipping_total' => 3000,
        'tax_total' => 25500, 'total' => 153000,
        'shipping_address' => ['first_name' => 'Karim', 'last_name' => 'Tazi', 'address1' => '12 rue Atlas', 'city' => 'Fès', 'country' => 'MA'],
        ...$attributes,
    ]);
    $order->items()->create(['variant_id' => $caftan->id, 'product_id' => $caftan->product_id, 'title' => 'Caftan', 'price' => 64000, 'quantity' => 2, 'total' => 128000]);
    $order->items()->create(['variant_id' => $babouches->id, 'product_id' => $babouches->product_id, 'title' => 'Babouches', 'price' => 22000, 'quantity' => 1, 'total' => 22000]);

    return [$order->fresh('items'), $caftan, $babouches];
}

test('an order can be edited: quantity, removal, added product, stock and totals', function () {
    [$order, $caftan, $babouches] = editableOrder();
    $sac = Product::factory()->withVariant(45000)->create(['title' => 'Sac'])->variants()->first();
    $sac->forceFill(['stock' => 3, 'track_inventory' => true])->save();
    [$caftanItem, $babouchesItem] = $order->items->all();

    Livewire::actingAs(staff(['orders']))->test(Edit::class, ['order' => $order])
        ->set("quantities.{$caftanItem->id}", '1')
        ->set("quantities.{$babouchesItem->id}", '0')
        ->call('addVariant', $sac->id)
        ->call('addVariant', $sac->id)
        ->assertSee('Nouveau total')
        ->set('reason', 'Le client a changé d\'avis')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.orders.show', $order));

    $order->refresh()->load('items');
    expect($order->items->pluck('quantity', 'title')->all())->toBe(['Caftan' => 1, 'Sac' => 2])
        ->and($order->subtotal)->toBe(64000 + 90000)
        ->and($order->shipping_total)->toBe(3000)
        ->and($order->total)->toBe(157000)
        ->and($order->tax_total)->toBe(26167) // 1570 TTC with 20 % VAT included
        ->and($caftan->fresh()->stock)->toBe(11)
        ->and($babouches->fresh()->stock)->toBe(6)
        ->and($sac->fresh()->stock)->toBe(1)
        ->and(InventoryMovement::where('reason', 'order_edit')->count())->toBe(3);

    $event = $order->events()->where('type', 'edited')->sole();
    expect($event->message)->toContain('retiré : Babouches ×1')
        ->toContain('Caftan : 2 → 1')
        ->toContain('ajouté : Sac ×2')
        ->toContain('Motif : Le client a changé d\'avis');
});

test('a paid order that costs more goes back to payment pending with the balance', function () {
    [$order, $caftan] = editableOrder(['financial_status' => FinancialStatus::Paid]);

    Livewire::actingAs(staff(['orders']))->test(Edit::class, ['order' => $order])
        ->set("quantities.{$order->items[0]->id}", '3')
        ->call('save')->assertHasNoErrors();

    $order->refresh();
    expect($order->financial_status)->toBe(FinancialStatus::Pending)
        ->and($order->total)->toBe(217000)
        ->and($order->events()->where('type', 'edited')->sole()->message)->toContain('Solde à encaisser : 640,00');
});

test('stock is checked and an order keeps at least one item', function () {
    [$order, $caftan] = editableOrder();

    Livewire::actingAs(staff(['orders']))->test(Edit::class, ['order' => $order])
        ->set("quantities.{$order->items[0]->id}", '20') // 18 more, 10 in stock
        ->assertSee('Stock insuffisant pour « Caftan »')
        ->call('save')
        ->assertHasErrors('edit');

    Livewire::actingAs(staff(['orders']))->test(Edit::class, ['order' => $order])
        ->set("quantities.{$order->items[0]->id}", '0')
        ->set("quantities.{$order->items[1]->id}", '0')
        ->call('save')
        ->assertHasErrors('edit');

    expect($caftan->fresh()->stock)->toBe(10)->and($order->fresh()->total)->toBe(153000);
});

test('fulfilled or cancelled orders cannot be edited, and staff needs the orders permission', function () {
    [$order] = editableOrder(['fulfillment_status' => 'fulfilled']);
    $this->actingAs(staff(['orders']))->get(route('admin.orders.edit', $order))->assertForbidden();

    [$open] = editableOrder();
    $this->actingAs(staff(['products']))->get(route('admin.orders.edit', $open))->assertForbidden();
    $this->actingAs(staff(['orders']))->get(route('admin.orders.edit', $open))->assertOk()->assertSee('Mettre à jour la commande');
});

test('an unknown variant id sent by the browser is refused', function () {
    [$order] = editableOrder();

    Livewire::actingAs(staff(['orders']))->test(Edit::class, ['order' => $order])
        ->call('addVariant', 999999)
        ->assertNotFound();

    expect(ProductVariant::find(999999))->toBeNull();
});
