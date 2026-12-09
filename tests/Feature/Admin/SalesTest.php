<?php

use App\Actions\CalculateTotals;
use App\Actions\Orders\CancelOrder;
use App\Actions\Orders\MarkOrderPaid;
use App\Actions\Orders\RefundOrder;
use App\Enums\FinancialStatus;
use App\Enums\FulfillmentStatus;
use App\Livewire\Admin\Analytics\Index as AnalyticsIndex;
use App\Livewire\Admin\Blog\Form as BlogForm;
use App\Livewire\Admin\Customers\Show as CustomerShow;
use App\Livewire\Admin\Discounts\Form as DiscountForm;
use App\Livewire\Admin\Home\Index;
use App\Livewire\Admin\Orders\Index as OrdersIndex;
use App\Livewire\Admin\Orders\Show as OrderShow;
use App\Livewire\Admin\Settings\Shipping;
use App\Models\ActivityLog;
use App\Models\BlogPost;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\ShippingZone;
use App\Notifications\OrderShipped;
use App\Support\DateRange;
use App\Support\SalesStats;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Order with one line of $quantity × $price (cents), stock already taken. */
function makeOrder(int $price = 10000, int $quantity = 2, int $stockLeft = 8, array $attributes = []): Order
{
    $product = Product::factory()->withVariant($price, $stockLeft)->create();
    $variant = $product->variants()->first();
    $customer = Customer::create(['first_name' => 'Salma', 'last_name' => 'Amrani', 'email' => fake()->unique()->safeEmail()]);

    $order = Order::create(array_merge([
        'customer_id' => $customer->id, 'email' => $customer->email,
        'subtotal' => $price * $quantity, 'shipping_total' => 0, 'tax_total' => 0, 'total' => $price * $quantity,
        'shipping_address' => ['first_name' => 'Salma', 'last_name' => 'Amrani', 'address1' => '1 rue Test', 'city' => 'Rabat', 'country' => 'MA'],
    ], $attributes));
    $order->items()->create([
        'variant_id' => $variant->id, 'product_id' => $product->id, 'title' => $product->title,
        'price' => $price, 'quantity' => $quantity, 'total' => $price * $quantity,
    ]);

    return $order;
}

test('sales screens are hidden without the matching permission', function () {
    $user = staff(['products']);
    $order = makeOrder();

    $this->actingAs($user)->get(route('admin.orders.index'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.orders.show', $order))->assertForbidden();
    $this->actingAs($user)->get(route('admin.customers.index'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.discounts.index'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.analytics.index'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.blog.index'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.settings.shipping'))->assertForbidden();
    Livewire::actingAs($user)->test(OrderShow::class, ['order' => $order])->assertForbidden();
});

test('back office pages render for the owner', function () {
    $order = makeOrder();
    $discount = Discount::create(['code' => 'promo10', 'type' => 'percentage', 'value' => 1000]);
    $post = BlogPost::create(['title' => 'Bonjour', 'slug' => 'bonjour', 'status' => 'draft']);
    $this->actingAs(owner());

    $this->get(route('admin.home'))->assertOk()->assertSee('Ventes');
    $this->get(route('admin.orders.index'))->assertOk()->assertSee($order->name());
    $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('Marquer comme payée');
    $this->get(route('admin.customers.index'))->assertOk()->assertSee('Salma Amrani');
    $this->get(route('admin.customers.show', $order->customer_id))->assertOk();
    $this->get(route('admin.discounts.index'))->assertOk()->assertSee('PROMO10');
    $this->get(route('admin.discounts.edit', $discount))->assertOk();
    $this->get(route('admin.analytics.index'))->assertOk();
    $this->get(route('admin.blog.index'))->assertOk()->assertSee('Bonjour');
    $this->get(route('admin.blog.edit', $post))->assertOk();
    $this->get(route('admin.settings.shipping'))->assertOk();
});

test('order number is id + 1000', function () {
    $order = makeOrder()->fresh();

    expect($order->number)->toBe($order->id + 1000)->and($order->name())->toBe('#'.($order->id + 1000));
});

test('marking an order paid is logged and only happens once', function () {
    $this->actingAs(staff(['orders']));
    $order = makeOrder();

    expect(app(MarkOrderPaid::class)->handle($order))->toBeTrue()
        ->and(app(MarkOrderPaid::class)->handle($order))->toBeFalse()
        ->and($order->fresh()->financial_status)->toBe(FinancialStatus::Paid)
        ->and($order->events()->where('type', 'paid')->count())->toBe(1)
        ->and(ActivityLog::where('action', 'order.paid')->count())->toBe(1);
});

test('fulfilling sends the shipping email through the queue', function () {
    Notification::fake();
    $this->actingAs(staff(['orders']));
    $order = makeOrder();

    Livewire::test(OrderShow::class, ['order' => $order])
        ->set('trackingNumber', 'AMN123MA')
        ->set('trackingUrl', 'https://suivi.example.com/AMN123MA')
        ->call('fulfill')->assertHasNoErrors();

    expect($order->fresh()->fulfillment_status)->toBe(FulfillmentStatus::Fulfilled)
        ->and($order->fresh()->tracking_number)->toBe('AMN123MA');
    Notification::assertSentOnDemand(OrderShipped::class);
});

test('tracking link must be http(s)', function () {
    $this->actingAs(staff(['orders']));

    Livewire::test(OrderShow::class, ['order' => makeOrder()])
        ->set('trackingUrl', 'javascript:alert(1)')
        ->call('fulfill')->assertHasErrors('trackingUrl');
});

test('refund restocks items and cannot exceed what was paid', function () {
    Notification::fake();
    $this->actingAs(staff(['orders']));
    $order = makeOrder(price: 10000, quantity: 2, stockLeft: 8, attributes: ['financial_status' => FinancialStatus::Paid]);
    $item = $order->items()->first();

    // Too much money: rejected, nothing changes.
    expect(fn () => app(RefundOrder::class)->handle($order, [], 20001, false))->toThrow(ValidationException::class);

    app(RefundOrder::class)->handle($order, [$item->id => 1], 10000, true, 'Taille');

    $order->refresh();
    expect($order->refunded_total)->toBe(10000)
        ->and($order->financial_status)->toBe(FinancialStatus::PartiallyRefunded)
        ->and($item->fresh()->refunded_quantity)->toBe(1)
        ->and(ProductVariant::find($item->variant_id)->stock)->toBe(9);

    // Cannot refund more units than remain.
    expect(fn () => app(RefundOrder::class)->handle($order, [$item->id => 2], 0, true))->toThrow(ValidationException::class);

    app(RefundOrder::class)->handle($order->fresh(), [$item->id => 1], 10000, false);
    expect($order->fresh()->financial_status)->toBe(FinancialStatus::Refunded);
});

test('a pending order cannot be refunded', function () {
    $this->actingAs(staff(['orders']));
    $order = makeOrder();

    expect(fn () => app(RefundOrder::class)->handle($order, [], 1000, false))->toThrow(ValidationException::class);
});

test('cancelling puts stock back once and frees the discount use', function () {
    Notification::fake();
    $this->actingAs(staff(['orders']));
    Discount::create(['code' => 'X10', 'type' => 'percentage', 'value' => 1000])->forceFill(['used_count' => 1])->save();
    $order = makeOrder(quantity: 3, stockLeft: 5, attributes: ['discount_code' => 'X10']);
    $variantId = $order->items()->value('variant_id');

    expect(app(CancelOrder::class)->handle($order, 'Demande du client'))->toBeTrue()
        ->and(app(CancelOrder::class)->handle($order, 'Demande du client'))->toBeFalse()
        ->and(ProductVariant::find($variantId)->stock)->toBe(8)
        ->and(Discount::where('code', 'X10')->value('used_count'))->toBe(0)
        ->and($order->fresh()->isCancelled())->toBeTrue();
});

test('cancel reason must be one of the list', function () {
    $this->actingAs(staff(['orders']));

    Livewire::test(OrderShow::class, ['order' => makeOrder()])
        ->set('cancelReason', '<script>')
        ->call('cancel')->assertHasErrors('cancelReason');
});

test('bulk actions on the order list are limited to 100 ids', function () {
    $this->actingAs(staff(['orders']));

    Livewire::test(OrdersIndex::class)
        ->set('selected', array_map('strval', range(1, 101)))
        ->call('archive')->assertHasErrors('selected');
});

test('order documents need a signed link', function () {
    $this->actingAs(owner());
    $order = makeOrder();

    $this->get(route('admin.orders.documents', ['type' => 'facture', 'ids' => $order->id]))->assertForbidden();
    $this->get(URL::temporarySignedRoute('admin.orders.documents', now()->addMinute(), ['type' => 'facture', 'ids' => $order->id]))
        ->assertOk()->assertHeader('content-type', 'application/pdf');
});

test('totals are computed on the server with discount, shipping and included tax', function () {
    Setting::put('taxes', ['rate' => 20, 'prices_include_tax' => true]);
    $zone = ShippingZone::create(['name' => 'Maroc', 'countries' => ['MA']]);
    $zone->rates()->create(['name' => 'Standard', 'price' => 3000]);
    $zone->rates()->create(['name' => 'Gratuite', 'price' => 0, 'min_subtotal' => 100000]);
    $discount = Discount::create(['code' => 'DIX', 'type' => 'percentage', 'value' => 1000]);

    $t = app(CalculateTotals::class)->handle([['price' => 25000, 'quantity' => 2, 'weight_grams' => 500]], $discount, ['country' => 'MA']);

    // 500 − 10 % = 450 + 30 shipping = 480 TTC, tax = 480 × 20 / 120 = 80
    expect($t['subtotal'])->toBe(50000)
        ->and($t['discount_total'])->toBe(5000)
        ->and($t['shipping_total'])->toBe(3000)
        ->and($t['total'])->toBe(48000)
        ->and($t['tax_total'])->toBe(8000);

    $free = app(CalculateTotals::class)->handle([['price' => 60000, 'quantity' => 2, 'weight_grams' => null]], null, ['country' => 'MA']);
    expect($free['shipping_total'])->toBe(0)->and($free['shipping_title'])->toBe('Gratuite');

    $nowhere = app(CalculateTotals::class)->handle([['price' => 1000, 'quantity' => 1, 'weight_grams' => null]], null, ['country' => 'FR']);
    expect($nowhere['shipping_available'])->toBeFalse();
});

test('discount status and rules', function () {
    $d = Discount::create(['code' => 'min', 'type' => 'fixed', 'value' => 5000, 'minimum_subtotal' => 20000, 'usage_limit' => 2]);

    expect($d->code)->toBe('MIN')
        ->and($d->status())->toBe('active')
        ->and($d->amountFor(3000))->toBe(3000) // never more than the subtotal
        ->and($d->rejectionFor(10000))->not->toBeNull()
        ->and($d->rejectionFor(20000))->toBeNull();

    $d->forceFill(['used_count' => 2])->save();
    expect($d->fresh()->status())->toBe('expired');

    $later = Discount::create(['code' => 'LATER', 'type' => 'percentage', 'value' => 1000, 'starts_at' => now()->addDay()]);
    expect($later->status())->toBe('scheduled');
});

test('discount form validates and saves cents', function () {
    $this->actingAs(staff(['discounts']));

    Livewire::test(DiscountForm::class)
        ->set('code', 'trop')->set('type', 'percentage')->set('value', '150')
        ->call('save')->assertHasErrors('value');

    Livewire::test(DiscountForm::class)
        ->set('code', 'ete 2026!')->set('value', '10')
        ->call('save')->assertHasErrors('code');

    Livewire::test(DiscountForm::class)
        ->set('code', 'ete26')->set('type', 'fixed')->set('value', '49,90')
        ->set('requirement', 'subtotal')->set('minimumSubtotal', '300')
        ->call('save')->assertHasNoErrors();

    $d = Discount::where('code', 'ETE26')->firstOrFail();
    expect($d->value)->toBe(4990)->and($d->minimum_subtotal)->toBe(30000)
        ->and(ActivityLog::where('action', 'discount.created')->exists())->toBeTrue();
});

test('shipping rates are saved in cents by settings users only', function () {
    $zone = ShippingZone::create(['name' => 'Maroc', 'countries' => ['MA']]);

    Livewire::actingAs(staff(['orders']))->test(Shipping::class)->assertForbidden();

    Livewire::actingAs(staff(['settings']))->test(Shipping::class)
        ->call('editRate', $zone->id)
        ->set('rateName', 'Express')->set('ratePrice', '45,50')
        ->call('saveRate')->assertHasNoErrors();

    expect($zone->rates()->first()->price)->toBe(4550);
});

test('customer note is saved and disabling is logged', function () {
    $this->actingAs(staff(['customers']));
    $customer = Customer::create(['first_name' => 'Omar', 'last_name' => 'Tazi', 'email' => 'omar@example.com']);

    Livewire::test(CustomerShow::class, ['customer' => $customer])
        ->set('note', 'Client fidèle')->set('tags', 'vip, vip, gros')
        ->call('saveNote')
        ->call('toggleDisabled');

    $customer->refresh();
    expect($customer->note)->toBe('Client fidèle')
        ->and($customer->tags)->toBe(['vip', 'gros'])
        ->and($customer->is_disabled)->toBeTrue()
        ->and(ActivityLog::where('action', 'customer.disabled')->exists())->toBeTrue();
});

test('blog posts are sanitized and slugged', function () {
    $this->actingAs(staff(['content']));

    Livewire::test(BlogForm::class)
        ->set('title', 'Mon premier article')
        ->set('body', '<p>Salut</p><script>alert(1)</script>')
        ->set('status', 'published')
        ->call('save')->assertHasNoErrors();

    $post = BlogPost::firstOrFail();
    expect($post->slug)->toBe('mon-premier-article')
        ->and($post->body)->not->toContain('<script>')
        ->and($post->published_at)->not->toBeNull();
});

test('analytics excludes cancelled orders and refunds', function () {
    $this->actingAs(staff(['analytics']));
    makeOrder(price: 10000, quantity: 1, attributes: ['refunded_total' => 2500, 'financial_status' => FinancialStatus::PartiallyRefunded]);
    makeOrder(price: 50000, quantity: 1, attributes: ['cancelled_at' => now()]);

    $stats = (new SalesStats('7'))->summary();
    expect($stats['sales'])->toBe(7500)->and($stats['orders'])->toBe(1);

    Livewire::test(AnalyticsIndex::class)->assertOk();
});

test('home shows sales cards and chart once there are orders', function () {
    makeOrder();

    Livewire::actingAs(owner())->test(Index::class)
        ->assertSee('Ventes par jour')
        ->assertSee('Panier moyen');
});

test('date range: only valid « du / au » ranges are accepted', function () {
    expect(DateRange::parse('2026-12-01', '2026-12-07'))->not->toBeNull()
        ->and(DateRange::parse('2026-12-07', '2026-12-01'))->toBeNull()       // reversed
        ->and(DateRange::parse('2026-02-30', '2026-03-01'))->toBeNull()       // invalid day
        ->and(DateRange::parse('2020-01-01', '2026-12-01'))->toBeNull()       // > 366 days
        ->and(DateRange::parse(today()->format('Y-m-d'), today()->addDay()->format('Y-m-d')))->toBeNull() // future
        ->and(DateRange::parse("2026-12-01' or 1=1", '2026-12-07'))->toBeNull();
});

test('orders and analytics filter by a custom date range', function () {
    $this->actingAs(owner());
    $old = makeOrder(price: 10000, quantity: 1, attributes: ['placed_at' => today()->subDays(20)->setTime(10, 0)]);
    $recent = makeOrder(price: 30000, quantity: 1, attributes: ['placed_at' => today()->subDays(2)->setTime(10, 0)]);
    $from = today()->subDays(3)->format('Y-m-d');
    $to = today()->format('Y-m-d');

    Livewire::test(OrdersIndex::class)
        ->call('applyRange', $from, $to)
        ->assertSet('period', 'custom')
        ->assertSee($recent->fresh()->name())
        ->assertDontSee($old->fresh()->name());

    Livewire::test(OrdersIndex::class)
        ->call('applyRange', $to, $from)
        ->assertHasErrors('range')
        ->assertSet('period', '');

    $stats = new SalesStats('custom', ...DateRange::parse($from, $to));
    expect($stats->summary()['sales'])->toBe(30000)
        ->and(count($stats->series()))->toBe(4);

    Livewire::test(AnalyticsIndex::class)->call('applyRange', $from, $to)->assertOk()->assertSee('Ventes par jour');
    Livewire::test(Index::class)->call('applyRange', $to, $to)->assertSee('Ventes par heure');
});
