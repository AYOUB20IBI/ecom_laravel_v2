<?php

use App\Actions\AdjustStock;
use App\Jobs\ImportProducts;
use App\Livewire\Admin\NotificationBell;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Notifications\TemplatedMail;
use App\Support\AdminNotifier;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function placedOrder(): Order
{
    return Order::create([
        'email' => 'karim@exemple.ma', 'subtotal' => 64000, 'shipping_title' => 'Standard', 'shipping_total' => 0, 'tax_total' => 0, 'total' => 64000,
        'shipping_address' => ['first_name' => 'Karim', 'last_name' => 'Tazi'],
    ]);
}

test('a new order rings the bell of staff with the orders permission, not of the others', function () {
    $orders = staff(['orders']);
    $products = staff(['products']);

    $order = placedOrder();

    expect($orders->notifications()->count())->toBe(1)
        ->and($products->notifications()->count())->toBe(0)
        ->and($orders->notifications()->first()->data)->toMatchArray(['kind' => 'order', 'title' => 'Nouvelle commande '.$order->name()]);

    Livewire::actingAs($orders)->test(NotificationBell::class)
        ->assertSee('Nouvelle commande '.$order->name())
        ->assertSee('Karim Tazi')
        ->call('visit', $orders->notifications()->first()->id)
        ->assertRedirect(route('admin.orders.show', $order, false));

    expect($orders->unreadNotifications()->count())->toBe(0);
});

test('the one who acts is not notified, and others cannot open my alerts', function () {
    $me = staff(['orders']);
    $other = staff(['orders']);
    $this->actingAs($me);
    placedOrder();

    expect($me->notifications()->count())->toBe(0)->and($other->notifications()->count())->toBe(1);

    Livewire::actingAs($me)->test(NotificationBell::class)->call('visit', $other->notifications()->first()->id)->assertNotFound();
});

test('stock going below the threshold alerts once, and e-mails the team when enabled', function () {
    Notification::fake();
    Setting::put('notifications', [...Setting::group('notifications'), 'staff_email' => 'equipe@exemple.ma', 'staff_low_stock' => true, 'low_stock_threshold' => 3]);
    $variant = Product::factory()->withVariant()->create()->variants()->first();
    $variant->forceFill(['stock' => 10, 'track_inventory' => true])->save();

    app(AdjustStock::class)->by($variant, -6); // 4: above
    app(AdjustStock::class)->by($variant, -2); // 2: crosses
    app(AdjustStock::class)->by($variant, -1); // 1: already low

    Notification::assertSentOnDemand(TemplatedMail::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'equipe@exemple.ma');
    Notification::assertSentOnDemandTimes(TemplatedMail::class, 1);
});

test('the bell is in the database for low stock', function () {
    $user = staff(['products']);
    $variant = Product::factory()->withVariant()->create()->variants()->first();
    $variant->forceFill(['stock' => 6, 'track_inventory' => true])->save();

    app(AdjustStock::class)->by($variant, -6);

    expect($user->notifications()->sole()->data)->toMatchArray(['kind' => 'stock', 'title' => 'Rupture de stock']);

    Livewire::actingAs($user)->test(NotificationBell::class)->call('markAllRead');
    expect($user->unreadNotifications()->count())->toBe(0);
});

test('imports do not ring the bell', function () {
    Storage::fake('local');
    $user = staff(['products', 'orders']);
    $other = staff(['orders', 'products']);
    $header = implode(',', ImportProducts::COLUMNS);
    Storage::disk('local')->put('imports/p.csv', $header."\npolo,Polo,,active");

    ImportProducts::start($user->id, 'imports/p.csv');
    AdminNotifier::muted(fn () => placedOrder());

    expect($other->notifications()->count())->toBe(0);
});
