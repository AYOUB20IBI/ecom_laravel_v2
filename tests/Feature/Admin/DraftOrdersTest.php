<?php

use App\Enums\FinancialStatus;
use App\Livewire\Admin\DraftOrders\Form;
use App\Livewire\Admin\DraftOrders\Index;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\DraftOrder;
use App\Models\Order;
use App\Models\Product;
use Livewire\Livewire;

function draftVariant(int $price = 15000, int $stock = 5)
{
    return Product::factory()->withVariant($price, $stock)->create(['title' => 'Caftan brodé'])->variants()->first();
}

function draftAddress(): array
{
    return ['first_name' => 'Salma', 'last_name' => 'Amrani', 'phone' => '', 'address1' => '1 rue Test', 'address2' => '', 'city' => 'Rabat', 'zip' => '', 'country' => 'MA'];
}

test('draft orders need the orders permission', function () {
    $this->actingAs(staff(['products']))->get(route('admin.draft-orders.index'))->assertForbidden();
    $this->actingAs(staff(['products']))->get(route('admin.draft-orders.create'))->assertForbidden();
    $this->actingAs(staff(['orders']))->get(route('admin.draft-orders.index'))->assertOk();
    $this->actingAs(staff(['orders']))->get(route('admin.draft-orders.create'))->assertOk();
});

test('a draft is saved without prices and totals come from the variants', function () {
    $variant = draftVariant(15000);

    Livewire::actingAs(staff(['orders']))->test(Form::class)
        ->set('productSearch', 'Caftan')
        ->assertSee('Caftan brodé')
        ->call('addVariant', $variant->id)
        ->call('addVariant', $variant->id)
        ->assertSet('lines', [['variant_id' => $variant->id, 'quantity' => 2]])
        ->set('email', 'client@example.com')
        ->call('save')
        ->assertHasNoErrors();

    $draft = DraftOrder::sole();
    expect($draft->items)->toBe([['variant_id' => $variant->id, 'quantity' => 2]])
        ->and($draft->totals()['subtotal'])->toBe(30000);

    // Price change on the product is picked up (never trusted from the draft).
    $variant->update(['price' => 10000]);
    expect($draft->fresh()->totals()['subtotal'])->toBe(20000);
});

test('completing a draft creates the order, takes stock and closes the draft', function () {
    $variant = draftVariant(15000, 5);
    $customer = Customer::create(['first_name' => 'Salma', 'last_name' => 'Amrani', 'email' => 'salma@example.com']);
    $draft = DraftOrder::create(['items' => [['variant_id' => $variant->id, 'quantity' => 2]], 'shipping_address' => draftAddress()]);

    Livewire::actingAs(staff(['orders']))->test(Form::class, ['draftOrder' => $draft])
        ->call('selectCustomer', $customer->id)
        ->assertSet('email', 'salma@example.com')
        ->set('markPaid', true)
        ->call('complete')
        ->assertHasNoErrors();

    $order = Order::sole();
    expect($order->total)->toBe(30000)
        ->and($order->customer_id)->toBe($customer->id)
        ->and($order->financial_status)->toBe(FinancialStatus::Paid)
        ->and($order->items()->sole()->price)->toBe(15000)
        ->and($variant->fresh()->stock)->toBe(3)
        ->and($draft->fresh()->status)->toBe('completed')
        ->and($draft->fresh()->order_id)->toBe($order->id)
        ->and($customer->fresh()->orders_count)->toBe(1);

    // A completed draft is read-only.
    Livewire::actingAs(staff(['orders']))->test(Form::class, ['draftOrder' => $draft->fresh()])
        ->call('addVariant', $variant->id)->assertForbidden();
});

test('a draft cannot be completed with more than the stock', function () {
    $variant = draftVariant(15000, 1);
    $draft = DraftOrder::create(['items' => [['variant_id' => $variant->id, 'quantity' => 3]], 'email' => 'a@example.com', 'shipping_address' => draftAddress()]);

    Livewire::actingAs(staff(['orders']))->test(Form::class, ['draftOrder' => $draft])
        ->call('complete')
        ->assertHasErrors('items');

    expect(Order::count())->toBe(0)->and($variant->fresh()->stock)->toBe(1)->and($draft->fresh()->isOpen())->toBeTrue();
});

test('a draft needs an email and an address before becoming an order', function () {
    $variant = draftVariant();
    $draft = DraftOrder::create(['items' => [['variant_id' => $variant->id, 'quantity' => 1]]]);

    Livewire::actingAs(staff(['orders']))->test(Form::class, ['draftOrder' => $draft])
        ->call('complete')->assertHasErrors('email')
        ->set('email', 'a@example.com')
        ->call('complete')->assertHasErrors('address');

    expect(Order::count())->toBe(0);
});

test('a valid discount code is applied and counted, an invalid one blocks the order', function () {
    $variant = draftVariant(20000, 5);
    $discount = Discount::create(['code' => 'ETE10', 'type' => 'percentage', 'value' => 1000, 'is_active' => true]);
    $draft = DraftOrder::create(['items' => [['variant_id' => $variant->id, 'quantity' => 1]], 'email' => 'a@example.com', 'shipping_address' => draftAddress()]);

    Livewire::actingAs(staff(['orders']))->test(Form::class, ['draftOrder' => $draft])
        ->set('discountCode', 'NOPE')
        ->assertSee('Ce code promo n')
        ->call('complete')
        ->assertHasErrors('discountCode');
    expect(Order::count())->toBe(0);

    Livewire::actingAs(staff(['orders']))->test(Form::class, ['draftOrder' => $draft->fresh()])
        ->set('discountCode', 'ete10')
        ->call('complete')
        ->assertHasNoErrors();

    expect(Order::sole()->discount_total)->toBe(2000)
        ->and(Order::sole()->total)->toBe(18000)
        ->and($discount->fresh()->used_count)->toBe(1);
});

test('the draft list shows open drafts with their total', function () {
    $variant = draftVariant(12000);
    DraftOrder::create(['items' => [['variant_id' => $variant->id, 'quantity' => 2]], 'email' => 'liste@example.com']);

    Livewire::actingAs(staff(['orders']))->test(Index::class)
        ->assertSee('#D')
        ->assertSee('liste@example.com')
        ->assertSee('240,00');
});
