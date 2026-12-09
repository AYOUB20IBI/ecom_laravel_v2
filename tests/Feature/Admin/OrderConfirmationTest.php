<?php

use App\Actions\Orders\ConfirmOrder;
use App\Enums\ConfirmationStatus;
use App\Livewire\Admin\Orders\Index;
use App\Livewire\Admin\Orders\Show;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\Product;
use Livewire\Livewire;

function codOrder(array $attributes = []): Order
{
    return Order::create([
        'email' => 'youssef@exemple.ma', 'phone' => '06 12 34 56 78', 'subtotal' => 30000, 'shipping_title' => 'Livraison standard',
        'shipping_total' => 0, 'tax_total' => 0, 'total' => 30000,
        'shipping_address' => ['first_name' => 'Youssef', 'last_name' => 'Amrani', 'address1' => '5 rue Fès', 'city' => 'Tanger', 'country' => 'MA'],
        ...$attributes,
    ]);
}

test('new orders wait for confirmation and appear in the « À confirmer » tab', function () {
    $pending = codOrder();
    $imported = codOrder(['confirmation_status' => null]);

    expect($pending->fresh()->confirmation_status)->toBe(ConfirmationStatus::Pending)
        ->and($imported->fresh()->confirmation_status)->toBeNull();

    Livewire::actingAs(staff(['orders']))->test(Index::class)
        ->set('tab', 'to_confirm')
        ->assertSee($pending->name())
        ->assertDontSee($imported->name());
});

test('the team records unreachable attempts, then the confirmation, from the order page', function () {
    $order = codOrder();
    $user = staff(['orders']);

    Livewire::actingAs($user)->test(Show::class, ['order' => $order])
        ->assertSee('À confirmer')
        ->assertSeeHtml('https://wa.me/212612345678?text=')
        ->call('confirm', 'unreachable')
        ->call('confirm', 'unreachable')
        ->set('confirmationNote', 'Livrer après 18 h')
        ->call('confirm', 'confirmed')
        ->assertHasNoErrors();

    $order->refresh();
    expect($order->confirmation_status)->toBe(ConfirmationStatus::Confirmed)
        ->and($order->confirmation_attempts)->toBe(2)
        ->and($order->confirmed_at)->not->toBeNull()
        ->and($order->events()->where('type', 'confirmation')->count())->toBe(3)
        ->and($order->events()->where('type', 'confirmation')->latest('id')->first()->message)->toContain('Livrer après 18 h')
        ->and(ActivityLog::where('action', 'order.confirmed')->count())->toBe(1);
});

test('a declined order is cancelled and its stock put back', function () {
    $variant = Product::factory()->withVariant(30000)->create(['title' => 'Djellaba'])->variants()->first();
    $variant->forceFill(['stock' => 4, 'track_inventory' => true])->save();
    $order = codOrder();
    $order->items()->create(['variant_id' => $variant->id, 'product_id' => $variant->product_id, 'title' => 'Djellaba', 'price' => 30000, 'quantity' => 1, 'total' => 30000]);

    Livewire::actingAs(staff(['orders']))->test(Show::class, ['order' => $order])->call('confirm', 'declined');

    $order->refresh();
    expect($order->confirmation_status)->toBe(ConfirmationStatus::Declined)
        ->and($order->isCancelled())->toBeTrue()
        ->and($order->cancel_reason)->toBe('Annulée par le client')
        ->and($variant->fresh()->stock)->toBe(5);
});

test('bulk confirmation, unknown status and permissions', function () {
    $a = codOrder();
    $b = codOrder();

    Livewire::actingAs(staff(['orders']))->test(Index::class)
        ->set('selected', [(string) $a->id, (string) $b->id])
        ->call('markConfirmed');
    expect($a->fresh()->confirmation_status)->toBe(ConfirmationStatus::Confirmed)
        ->and($b->fresh()->confirmation_status)->toBe(ConfirmationStatus::Confirmed);

    $c = codOrder();
    Livewire::actingAs(staff(['orders']))->test(Show::class, ['order' => $c])->call('confirm', 'bogus')->assertStatus(422);
    expect($c->fresh()->confirmation_status)->toBe(ConfirmationStatus::Pending);

    $this->actingAs(staff(['products']))->get(route('admin.orders.show', $c))->assertForbidden();
});

test('phone numbers are turned into WhatsApp numbers', function () {
    expect(ConfirmOrder::whatsappNumber('06 12 34 56 78'))->toBe('212612345678')
        ->and(ConfirmOrder::whatsappNumber('+212 7 00 11 22 33'))->toBe('212700112233')
        ->and(ConfirmOrder::whatsappNumber('0033 6 12 34 56 78'))->toBe('33612345678')
        ->and(ConfirmOrder::whatsappNumber('abc'))->toBeNull()
        ->and(ConfirmOrder::whatsappNumber(null))->toBeNull();
});
