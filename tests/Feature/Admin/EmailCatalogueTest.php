<?php

use App\Actions\Orders\ConfirmOrder;
use App\Actions\Orders\ManageReturn;
use App\Enums\ConfirmationStatus;
use App\Enums\FinancialStatus;
use App\Livewire\Admin\Settings\Notifications;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Notifications\TemplatedMail;
use App\Support\EmailTemplates;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

function catalogueOrder(array $attributes = []): Order
{
    $variant = Product::factory()->withVariant(30000)->create(['title' => 'Babouches'])->variants()->first();
    $order = Order::create([
        'email' => 'nadia@exemple.ma', 'phone' => '0612345678', 'subtotal' => 30000, 'shipping_title' => 'Livraison standard',
        'shipping_total' => 0, 'tax_total' => 0, 'total' => 30000, 'financial_status' => FinancialStatus::Paid, 'fulfillment_status' => 'fulfilled',
        'shipping_address' => ['first_name' => 'Nadia', 'last_name' => 'Bennani', 'address1' => '8 rue Atlas', 'city' => 'Fès', 'country' => 'MA'],
        ...$attributes,
    ]);
    $order->items()->create(['variant_id' => $variant->id, 'product_id' => $variant->product_id, 'title' => 'Babouches', 'price' => 30000, 'quantity' => 1, 'total' => 30000]);

    return $order->fresh('items');
}

test('the notifications screen lists every e-mail with who receives it', function () {
    Setting::put('notifications', [...Setting::group('notifications'), 'recipients' => ['staff_new_order' => ['equipe@exemple.ma']]]);

    $screen = Livewire::actingAs(staff(['settings']))->test(Notifications::class);
    foreach (EmailTemplates::DEFINITIONS as $definition) {
        $screen->assertSee($definition['label']);
    }
    $screen->assertSee('Le client (E-mail saisi à la commande)')
        ->assertSee('equipe@exemple.ma')
        ->assertSee('Toujours envoyé')
        ->assertSee('Actif quand la boutique sera en ligne');

    Livewire::actingAs(staff(['orders']))->test(Notifications::class)->assertForbidden();
});

test('each team alert gets its own list of e-mails, validated', function () {
    $user = staff(['settings']);

    Livewire::actingAs($user)->test(Notifications::class)
        ->set('recipients.staff_new_order', 'pas-un-email, equipe@exemple.ma')
        ->call('save')
        ->assertHasErrors('recipients.staff_new_order');

    $tooMany = collect(range(1, EmailTemplates::MAX_RECIPIENTS + 1))->map(fn ($i) => "a{$i}@exemple.ma")->implode(',');
    Livewire::actingAs($user)->test(Notifications::class)
        ->set('recipients.staff_new_order', $tooMany)
        ->call('save')
        ->assertHasErrors('recipients.staff_new_order');

    Livewire::actingAs($user)->test(Notifications::class)
        ->set('recipients.staff_new_order', 'Gerant@Exemple.ma; equipe@exemple.ma, equipe@exemple.ma')
        ->set('recipients.staff_low_stock', 'stock@exemple.ma')
        ->set('emails.staff_low_stock', true)
        ->set('emails.refund', false)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('recipients.staff_new_order', 'gerant@exemple.ma, equipe@exemple.ma');

    expect(EmailTemplates::staffRecipients('staff_new_order'))->toBe(['gerant@exemple.ma', 'equipe@exemple.ma'])
        ->and(EmailTemplates::staffRecipients('staff_low_stock'))->toBe(['stock@exemple.ma'])
        ->and(EmailTemplates::enabled('staff_low_stock'))->toBeTrue()
        ->and(EmailTemplates::enabled('refund'))->toBeFalse()
        ->and(EmailTemplates::enabled('team_invitation'))->toBeTrue() // always sent
        ->and(ActivityLog::where('action', 'settings.notifications_updated')->exists())->toBeTrue();
});

test('a team alert is e-mailed to every address of its list, and not when it is off', function () {
    Notification::fake();
    Setting::put('notifications', [...Setting::group('notifications'), 'staff_new_return' => true,
        'recipients' => ['staff_new_return' => ['sav@exemple.ma', 'gerant@exemple.ma']]]);
    $order = catalogueOrder();

    app(ManageReturn::class)->open($order, [$order->items->first()->id => 1], 'return', 'Taille', null);

    foreach (['sav@exemple.ma', 'gerant@exemple.ma'] as $email) {
        Notification::assertSentOnDemand(TemplatedMail::class, fn ($n, $c, $notifiable) => $n->key === 'staff_new_return' && $notifiable->routes['mail'] === $email);
    }
    Notification::assertSentOnDemand(TemplatedMail::class, fn ($n, $c, $notifiable) => $n->key === 'return_created'
        && $notifiable->routes['mail'] === 'nadia@exemple.ma'
        && str_contains($n->vars['articles_retour'], '1 × Babouches')
        && $n->vars['retour'] === $order->name().'-R1');
    Notification::assertSentOnDemandTimes(TemplatedMail::class, 3);

    // Turned off: nothing goes to the team.
    Notification::fake();
    Setting::put('notifications', [...Setting::group('notifications'), 'staff_new_return' => false]);
    $other = catalogueOrder();
    app(ManageReturn::class)->open($other, [$other->items->first()->id => 1], 'return', null, null);
    Notification::assertSentOnDemandTimes(TemplatedMail::class, 1); // the customer's only
});

test('the confirmation e-mails: confirmed to the customer, declined to the team', function () {
    Notification::fake();
    Setting::put('notifications', [...Setting::group('notifications'), 'staff_order_declined' => true,
        'recipients' => ['staff_order_declined' => ['equipe@exemple.ma']]]);

    app(ConfirmOrder::class)->handle(catalogueOrder(['fulfillment_status' => 'unfulfilled']), ConfirmationStatus::Confirmed);
    Notification::assertSentOnDemand(TemplatedMail::class, fn ($n, $c, $notifiable) => $n->key === 'order_confirmed' && $notifiable->routes['mail'] === 'nadia@exemple.ma'
        && str_contains(implode(' ', $n->toMail($notifiable)->introLines), '8 rue Atlas'));

    $this->actingAs(owner());
    app(ConfirmOrder::class)->handle(catalogueOrder(['fulfillment_status' => 'unfulfilled']), ConfirmationStatus::Declined);
    Notification::assertSentOnDemand(TemplatedMail::class, fn ($n, $c, $notifiable) => $n->key === 'staff_order_declined' && $notifiable->routes['mail'] === 'equipe@exemple.ma');

    // A customer e-mail turned off is not sent.
    Notification::fake();
    Setting::put('notifications', [...Setting::group('notifications'), 'order_confirmed' => false]);
    app(ConfirmOrder::class)->handle(catalogueOrder(['fulfillment_status' => 'unfulfilled']), ConfirmationStatus::Confirmed);
    Notification::assertNothingSent();
});

test('the template editor shows who receives the e-mail', function () {
    Setting::put('notifications', [...Setting::group('notifications'), 'recipients' => ['staff_low_stock' => ['stock@exemple.ma']]]);

    $this->actingAs(staff(['settings']))->get(route('admin.settings.email-templates.edit', 'staff_low_stock'))
        ->assertOk()->assertSee('Envoyé à')->assertSee('stock@exemple.ma');
    $this->get(route('admin.settings.email-templates.edit', 'gift_card_issued'))
        ->assertOk()->assertSee('Le client');
});
