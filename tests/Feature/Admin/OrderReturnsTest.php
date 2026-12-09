<?php

use App\Enums\FinancialStatus;
use App\Livewire\Admin\Orders\Returns;
use App\Livewire\Admin\Orders\Show;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\Setting;
use Livewire\Livewire;

/** Fulfilled, paid order: 2 × Caftan M (640). The product also has a size L. */
function returnableOrder(array $attributes = []): array
{
    Setting::put('taxes', ['rate' => 20, 'prices_include_tax' => true]);
    $product = Product::factory()->withVariant(64000)->create(['title' => 'Caftan']);
    $m = $product->variants()->first();
    $m->forceFill(['option1' => 'M', 'stock' => 5, 'track_inventory' => true])->save();
    $l = $product->variants()->make(['option1' => 'L', 'price' => 70000, 'position' => 2]);
    $l->forceFill(['stock' => 3, 'track_inventory' => true])->save();

    $order = Order::create([
        'email' => 'salma@exemple.ma', 'financial_status' => FinancialStatus::Paid, 'fulfillment_status' => 'fulfilled',
        'subtotal' => 128000, 'shipping_title' => 'Livraison standard', 'shipping_total' => 0, 'tax_total' => 21333, 'total' => 128000,
        'shipping_address' => ['first_name' => 'Salma', 'last_name' => 'Idrissi', 'address1' => '3 av. Hassan II', 'city' => 'Rabat', 'country' => 'MA'],
        ...$attributes,
    ]);
    $item = $order->items()->create(['variant_id' => $m->id, 'product_id' => $product->id, 'title' => 'Caftan', 'variant_title' => 'M', 'price' => 64000, 'quantity' => 2, 'total' => 128000]);

    return [$order->fresh('items'), $item, $m, $l];
}

test('a return is opened, received with restock, then refunded from the order page', function () {
    [$order, $item, $m] = returnableOrder();
    $user = staff(['orders']);

    Livewire::actingAs($user)->test(Returns::class, ['orderId' => $order->id])
        ->assertSee('Créer un retour')
        ->call('openReturn')
        ->set("returnQuantities.{$item->id}", '1')
        ->set('returnReason', 'Taille trop petite')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee($order->name().'-R1');

    $return = OrderReturn::sole();
    expect($return->status)->toBe('requested')->and($return->items)->toBe([['order_item_id' => $item->id, 'quantity' => 1]]);

    Livewire::actingAs($user)->test(Returns::class, ['orderId' => $order->id])
        ->call('startReceive', $return->id)
        ->set('receiveRestock', true)
        ->call('receive')
        ->assertHasNoErrors()
        ->call('refund', $return->id)
        ->assertDispatched('return-refund', quantities: [$item->id => 1], restocked: true);

    expect($return->fresh()->status)->toBe('received')
        ->and($m->fresh()->stock)->toBe(6)
        ->and((int) InventoryMovement::where('reason', 'return')->sum('change'))->toBe(1);

    // The order page opens the refund dialog prefilled, without restocking twice.
    Livewire::actingAs($user)->test(Show::class, ['order' => $order])
        ->call('refundFromReturn', [$item->id => 1], true)
        ->assertSet("refundQuantities.{$item->id}", '1')
        ->assertSet('refundRestock', false)
        ->assertSet('refundAmount', '640.00');

    expect($order->events()->where('type', 'return')->count())->toBe(2);
});

test('an exchange creates the replacement order at close, with the returned value deducted', function () {
    [$order, $item, $m, $l] = returnableOrder();
    $user = staff(['orders']);

    Livewire::actingAs($user)->test(Returns::class, ['orderId' => $order->id])
        ->call('openReturn')
        ->set('returnType', 'exchange')
        ->set("returnQuantities.{$item->id}", '1')
        ->set("returnReplacements.{$item->id}", (string) $l->id)
        ->call('save')->assertHasNoErrors();

    $return = OrderReturn::sole();
    expect($return->exchange_items)->toBe([['variant_id' => $l->id, 'quantity' => 1]]);

    Livewire::actingAs($user)->test(Returns::class, ['orderId' => $order->id])
        ->call('close', $return->id)
        ->assertHasErrors('return'); // must be received first

    Livewire::actingAs($user)->test(Returns::class, ['orderId' => $order->id])
        ->call('startReceive', $return->id)->call('receive')
        ->call('close', $return->id)->assertHasNoErrors();

    $exchange = $return->fresh()->exchangeOrder;
    expect($return->fresh()->status)->toBe('closed')
        ->and($exchange->items->sole()->variant_id)->toBe($l->id)
        ->and($exchange->subtotal)->toBe(70000)
        ->and($exchange->discount_total)->toBe(64000)
        ->and($exchange->total)->toBe(6000) // 60 MAD balance to pay
        ->and($exchange->financial_status)->toBe(FinancialStatus::Pending)
        ->and($l->fresh()->stock)->toBe(2)
        ->and($m->fresh()->stock)->toBe(6);
});

test('quantities are limited to what is still returnable, and only fulfilled orders accept returns', function () {
    [$order, $item] = returnableOrder();
    $user = staff(['orders']);

    Livewire::actingAs($user)->test(Returns::class, ['orderId' => $order->id])
        ->call('openReturn')->set("returnQuantities.{$item->id}", '2')->call('save')->assertHasNoErrors();

    Livewire::actingAs($user)->test(Returns::class, ['orderId' => $order->id])
        ->call('openReturn')->set("returnQuantities.{$item->id}", '1')->call('save')
        ->assertHasErrors("returnQuantities.{$item->id}");

    [$unfulfilled, $other] = returnableOrder(['fulfillment_status' => 'unfulfilled']);
    Livewire::actingAs($user)->test(Returns::class, ['orderId' => $unfulfilled->id])
        ->assertDontSeeHtml('wire:click="openReturn"')
        ->set("returnQuantities.{$other->id}", '1')->call('save')
        ->assertHasErrors('return');

    expect(OrderReturn::count())->toBe(1);
});

test('a return of another order cannot be touched and the returns list needs the orders permission', function () {
    [$order] = returnableOrder();
    [$other, $otherItem] = returnableOrder();
    $foreign = OrderReturn::create(['order_id' => $other->id, 'items' => [['order_item_id' => $otherItem->id, 'quantity' => 1]]]);

    Livewire::actingAs(staff(['orders']))->test(Returns::class, ['orderId' => $order->id])
        ->call('cancelReturn', $foreign->id)
        ->assertNotFound();
    expect($foreign->fresh()->status)->toBe('requested');

    $this->actingAs(staff(['products']))->get(route('admin.returns.index'))->assertForbidden();
    $this->actingAs(staff(['orders']))->get(route('admin.returns.index'))->assertOk()->assertSee($other->name().'-R1');
});
