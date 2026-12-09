<?php

use App\Livewire\Admin\GlobalSearch;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use Livewire\Livewire;

test('global search finds orders, products, customers and screens', function () {
    $customer = Customer::create(['email' => 'lina@exemple.ma', 'first_name' => 'Lina', 'last_name' => 'Squalli', 'phone' => '0692896288']);
    $order = Order::create(['customer_id' => $customer->id, 'email' => 'lina@exemple.ma', 'subtotal' => 1000, 'shipping_title' => 'S', 'shipping_total' => 0, 'tax_total' => 0, 'total' => 1000, 'shipping_address' => ['first_name' => 'Lina', 'last_name' => 'Squalli']]);
    $product = Product::factory()->withVariant()->create(['title' => 'Caftan Lina']);

    Livewire::actingAs(owner())->test(GlobalSearch::class)
        ->set('q', 'lina')
        ->assertSee($order->name().' · Lina Squalli')
        ->assertSee('Caftan Lina')
        ->assertSee(route('admin.products.edit', $product))
        ->assertSee(route('admin.customers.show', $customer))
        ->set('q', $order->name())
        ->assertSee(route('admin.orders.show', $order))
        ->set('q', 'taxes')
        ->assertSee('Taxes')
        ->assertSee(route('admin.settings.taxes'));
});

test('global search only shows what the user may see', function () {
    Customer::create(['email' => 'lina@exemple.ma', 'first_name' => 'Lina', 'last_name' => 'Squalli']);
    Product::factory()->withVariant()->create(['title' => 'Caftan Lina']);

    Livewire::actingAs(staff(['products']))->test(GlobalSearch::class)
        ->set('q', 'lina')
        ->assertSee('Caftan Lina')
        ->assertDontSee('Squalli')
        ->set('q', 'taxes')
        ->assertDontSee(route('admin.settings.taxes'));
});
