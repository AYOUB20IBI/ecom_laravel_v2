<?php

use App\Enums\FinancialStatus;
use App\Http\Controllers\Site\PaymentController;
use App\Livewire\Admin\Orders\Show;
use App\Livewire\Admin\Settings\Payments\Edit;
use App\Livewire\Admin\Settings\Payments\Index;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\PaymentProvider;
use App\Models\PaymentTransaction;
use App\Payments\Gateways;
use App\Payments\Gateways\Payzone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/** Pending order of 1 000,00 MAD. */
function payableOrder(array $attributes = []): Order
{
    return Order::create([
        'email' => 'salma@exemple.ma', 'subtotal' => 100000, 'shipping_title' => 'Livraison standard', 'shipping_total' => 0,
        'tax_total' => 0, 'total' => 100000,
        'shipping_address' => ['first_name' => 'Salma', 'last_name' => 'Idrissi', 'address1' => '3 av. Hassan II', 'city' => 'Rabat', 'country' => 'MA'],
        ...$attributes,
    ])->fresh();
}

/** A connected, active gateway. */
function activeGateway(string $provider, array $credentials, array $attributes = []): PaymentProvider
{
    $method = PaymentProvider::for($provider);
    $method->update(['credentials' => $credentials, 'connection' => 'manual', 'mode' => 'test', 'verified_at' => now(), 'account_name' => 'Compte', 'is_active' => true, ...$attributes]);

    return $method->fresh();
}

function stripeSignature(string $payload, string $secret, ?int $time = null): string
{
    $time ??= time();

    return 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$payload, $secret);
}

test('cash on delivery is on by default and the screen lists every method', function () {
    $user = staff(['settings']);

    Livewire::actingAs($user)->test(Index::class)
        ->assertSee('Paiement à la livraison')->assertSee('Stripe')->assertSee('PayPal')->assertSee('Payzone')
        ->assertSee('Non connecté')
        ->call('toggle', 'cod') // the only active method stays on
        ->call('toggle', 'stripe'); // not connected: refused

    expect(PaymentProvider::for('cod')->is_active)->toBeTrue()
        ->and(PaymentProvider::for('stripe')->is_active)->toBeFalse();

    Livewire::actingAs(staff(['orders']))->test(Index::class)->assertForbidden();
    Livewire::actingAs(staff(['orders']))->test(Edit::class, ['provider' => 'stripe'])->assertForbidden();
});

test('Stripe keys are checked, stored encrypted, never shown again, and the method can be turned on', function () {
    Http::fake(['api.stripe.com/v1/account' => Http::response(['id' => 'acct_1', 'settings' => ['dashboard' => ['display_name' => 'Ma Boutique']]])]);
    $user = staff(['settings']);

    Livewire::actingAs($user)->test(Edit::class, ['provider' => 'stripe'])
        ->set('credentials.secret_key', 'sk_live_abc123')
        ->call('save')
        ->assertSet('verifyError', 'Mode test : utilisez une clé sk_test_.');
    Http::assertNothingSent();

    Livewire::actingAs($user)->test(Edit::class, ['provider' => 'stripe'])
        ->set('credentials.publishable_key', 'pk_test_xyz')
        ->set('credentials.secret_key', 'sk_test_abc123')
        ->set('credentials.webhook_secret', 'whsec_123')
        ->call('save')
        ->assertSet('verifyError', null)
        ->assertSet('credentials.secret_key', '')
        ->assertSet('credentials.publishable_key', 'pk_test_xyz')
        ->assertSee('Ma Boutique')
        ->assertDontSee('sk_test_abc123')
        ->call('toggleActive');

    $method = PaymentProvider::for('stripe');
    expect($method->is_active)->toBeTrue()
        ->and($method->credential('secret_key'))->toBe('sk_test_abc123')
        ->and(DB::table('payment_providers')->where('provider', 'stripe')->value('credentials'))->not->toContain('sk_test_abc123')
        ->and($method->statusLabel())->toBe('Actif · mode test')
        ->and(ActivityLog::where('action', 'payment_provider.verified')->exists())->toBeTrue()
        ->and(json_encode(ActivityLog::pluck('changes')))->not->toContain('sk_test_abc123');

    // An empty secret keeps the saved one.
    Livewire::actingAs($user)->test(Edit::class, ['provider' => 'stripe'])->call('save');
    expect(PaymentProvider::for('stripe')->credential('secret_key'))->toBe('sk_test_abc123');
});

test('a customer pays with Stripe from the payment link; the return and the webhook count once', function () {
    $method = activeGateway('stripe', ['secret_key' => 'sk_test_abc', 'webhook_secret' => 'whsec_test']);
    $order = payableOrder();
    Http::fake([
        'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1']),
        'api.stripe.com/v1/checkout/sessions/cs_test_1' => Http::response(['id' => 'cs_test_1', 'payment_status' => 'paid', 'amount_total' => 100000, 'currency' => 'mad', 'metadata' => ['order_id' => (string) $order->id]]),
    ]);

    $page = $this->get(PaymentController::link($order))->assertOk()->assertSee('Stripe')->assertSee('000,00 MAD');
    expect($page->headers->get('Content-Security-Policy'))->toContain("form-action 'self' https://checkout.stripe.com");
    $this->get(route('payments.show', ['order' => $order->number]))->assertForbidden(); // unsigned

    preg_match('#action="([^"]+/paiement/stripe[^"]*)"#', $page->getContent(), $m);
    $this->post(html_entity_decode($m[1]))->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_1');
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/checkout/sessions')
        && $request['line_items'][0]['price_data']['unit_amount'] == 100000 && $request['line_items'][0]['price_data']['currency'] === 'mad');

    $return = URL::temporarySignedRoute('payments.return', now()->addDay(), ['order' => $order->number, 'provider' => 'stripe']).'&session_id=cs_test_1';
    $this->get($return)->assertRedirect();
    $this->get($return)->assertRedirect(); // reloaded

    $order->refresh();
    expect($order->financial_status)->toBe(FinancialStatus::Paid)
        ->and($order->payment_method)->toBe('stripe')
        ->and($order->payment_reference)->toBe('cs_test_1')
        ->and(PaymentTransaction::count())->toBe(1);

    // The webhook of the same payment changes nothing more.
    $payload = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_test_1', 'payment_status' => 'paid', 'amount_total' => 100000, 'currency' => 'mad', 'metadata' => ['order_id' => (string) $order->id]]]]);
    $this->call('POST', '/webhooks/paiements/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => stripeSignature($payload, 'whsec_test'), 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk();
    expect(PaymentTransaction::count())->toBe(1);
    $this->get(PaymentController::link($order))->assertSee('votre paiement est confirmé');
});

test('Stripe webhooks are checked: bad signature refused, wrong amount not marked paid', function () {
    activeGateway('stripe', ['secret_key' => 'sk_test_abc', 'webhook_secret' => 'whsec_test']);
    $order = payableOrder();
    $payload = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_test_2', 'payment_status' => 'paid', 'amount_total' => 100, 'currency' => 'mad', 'metadata' => ['order_id' => (string) $order->id]]]]);

    $this->call('POST', '/webhooks/paiements/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => stripeSignature($payload, 'autre'), 'CONTENT_TYPE' => 'application/json'], $payload)->assertStatus(400);
    $this->call('POST', '/webhooks/paiements/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => stripeSignature($payload, 'whsec_test', time() - 3600), 'CONTENT_TYPE' => 'application/json'], $payload)->assertStatus(400);
    expect(PaymentTransaction::count())->toBe(0);

    $this->call('POST', '/webhooks/paiements/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => stripeSignature($payload, 'whsec_test'), 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk();
    expect($order->fresh()->financial_status)->toBe(FinancialStatus::Pending)
        ->and(PaymentTransaction::sole()->status)->toBe('mismatch');
});

test('PayPal converts the dirhams with the rate and captures on return', function () {
    $method = activeGateway('paypal', ['client_id' => 'client-abc', 'client_secret' => 'secret'], ['settings' => ['currency' => 'EUR', 'rate' => '0.092']]);
    $order = payableOrder();
    Http::fake([
        'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'tok']),
        'api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response(['id' => 'PAYPAL12345', 'links' => [['rel' => 'payer-action', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=PAYPAL12345']]]),
        'api-m.sandbox.paypal.com/v2/checkout/orders/PAYPAL12345/capture' => Http::response([
            'id' => 'PAYPAL12345', 'status' => 'COMPLETED',
            'purchase_units' => [['custom_id' => (string) $order->id, 'payments' => ['captures' => [['id' => 'CAP1', 'status' => 'COMPLETED', 'amount' => ['currency_code' => 'EUR', 'value' => '92.00']]]]]],
        ]),
    ]);

    $redirect = $method->gateway()->start($method, $order, 'https://boutique.test/retour', 'https://boutique.test/annuler');
    expect($redirect->url)->toBe('https://www.sandbox.paypal.com/checkoutnow?token=PAYPAL12345');
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/v2/checkout/orders')
        && $request['purchase_units'][0]['amount'] === ['currency_code' => 'EUR', 'value' => '92.00']);

    $this->get(URL::temporarySignedRoute('payments.return', now()->addDay(), ['order' => $order->number, 'provider' => 'paypal']).'&token=PAYPAL12345&PayerID=XYZ')->assertRedirect();
    expect($order->fresh()->financial_status)->toBe(FinancialStatus::Paid)->and($order->fresh()->payment_method)->toBe('paypal');

    expect(Gateways::convert(100000, '0.092'))->toBe(9200)->and(Gateways::convert(12345, '0,1'))->toBe(1235);
});

test('Payzone gets a signed request and confirms by its signed notification', function () {
    $method = activeGateway('payzone', ['merchant_account' => 'MaBoutique', 'secret_key' => 'pz-secret', 'notification_key' => 'pz-notif']);
    $order = payableOrder();

    $redirect = $method->gateway()->start($method, $order, 'https://boutique.test/retour', 'https://boutique.test/annuler');
    $payload = json_decode($redirect->fields['payload'], true);
    expect($redirect->method)->toBe('POST')
        ->and($redirect->url)->toBe(Payzone::DEFAULT_PAYWALL['test'])
        ->and($redirect->fields['signature'])->toBe(hash('sha256', 'pz-secret'.$redirect->fields['payload']))
        ->and($payload)->toMatchArray(['merchantAccount' => 'MaBoutique', 'price' => '1000.00', 'currency' => 'MAD', 'chargeId' => (string) $order->id]);

    // The page that posts to the paywall is allowed to.
    $page = $this->get(PaymentController::link($order));
    preg_match('#action="([^"]+/paiement/payzone[^"]*)"#', $page->getContent(), $m);
    $form = $this->post(html_entity_decode($m[1]))->assertOk()->assertSee('name="signature"', false);
    expect($form->headers->get('Content-Security-Policy'))->toContain('https://payment-sandbox.payzone.ma');

    $body = json_encode(['status' => 'CHARGED', 'id' => 'PZ-1', 'orderId' => (string) $order->id]);
    $this->call('POST', '/webhooks/paiements/payzone', [], [], [], ['HTTP_X_CALLBACK_SIGNATURE' => 'faux', 'CONTENT_TYPE' => 'application/json'], $body)->assertStatus(400);
    $this->call('POST', '/webhooks/paiements/payzone', [], [], [], ['HTTP_X_CALLBACK_SIGNATURE' => hash_hmac('sha256', $body, 'pz-notif'), 'CONTENT_TYPE' => 'application/json'], $body)
        ->assertOk()->assertJson(['status' => 'OK']);

    expect($order->fresh()->financial_status)->toBe(FinancialStatus::Paid)->and($order->fresh()->payment_reference)->toBe('PZ-1');
});

test('the order page gives the payment link while online payment is on', function () {
    $order = payableOrder();
    $user = staff(['orders']);

    Livewire::actingAs($user)->test(Show::class, ['order' => $order])->assertDontSee('Lien de paiement en ligne')->assertSee('Paiement à la livraison');
    activeGateway('stripe', ['secret_key' => 'sk_test_abc']);
    Livewire::actingAs($user)->test(Show::class, ['order' => $order])->assertSee('Lien de paiement en ligne')->assertSee('/commande/'.$order->number.'/paiement');

    // Cancelled or paid orders cannot be paid again.
    $order->update(['financial_status' => FinancialStatus::Paid]);
    $this->get(PaymentController::link($order))->assertSee('votre paiement est confirmé')->assertDontSee('Choisissez votre moyen de paiement');
});

test('« Se connecter avec Stripe » connects the account with OAuth', function () {
    config(['services.stripe.connect_client_id' => 'ca_123', 'services.stripe.platform_secret' => 'sk_test_platform']);
    Http::fake([
        'connect.stripe.com/oauth/token' => Http::response(['access_token' => 'sk_test_connected', 'stripe_publishable_key' => 'pk_test_c', 'stripe_user_id' => 'acct_9', 'livemode' => false]),
        'api.stripe.com/v1/account' => Http::response(['id' => 'acct_9', 'email' => 'owner@boutique.ma']),
    ]);
    $this->actingAs(owner());

    Livewire::test(Edit::class, ['provider' => 'stripe'])->assertSee('Se connecter avec Stripe')->assertSee('autorisez la boutique')
        ->assertSee('data-login-url="'.e(route('admin.settings.payments.connect', ['provider' => 'stripe', 'popup' => 1])).'"', false);
    $location = (string) $this->get(route('admin.settings.payments.connect', 'stripe'))->headers->get('Location');
    expect($location)->toStartWith('https://connect.stripe.com/oauth/authorize?')->toContain('client_id=ca_123');

    $this->get(route('admin.settings.payments.callback', ['provider' => 'stripe', 'state' => 'mauvais', 'code' => 'ac_1']))->assertRedirect();
    expect(PaymentProvider::for('stripe')->isConnected())->toBeFalse();

    $this->get(route('admin.settings.payments.connect', 'stripe'));
    $state = session('payment_connect.state');
    $this->get(route('admin.settings.payments.callback', ['provider' => 'stripe', 'state' => $state, 'code' => 'ac_1']))
        ->assertRedirect(route('admin.settings.payments.edit', 'stripe'));

    $method = PaymentProvider::for('stripe');
    expect($method->connection)->toBe('oauth')
        ->and($method->credential('secret_key'))->toBe('sk_test_connected')
        ->and($method->account_name)->toBe('owner@boutique.ma')
        ->and($method->isConnected())->toBeTrue();
});

test('in the popup, the connection ends on a page that closes itself and reloads the settings', function () {
    config(['services.stripe.connect_client_id' => 'ca_123', 'services.stripe.platform_secret' => 'sk_test_platform']);
    Http::fake([
        'connect.stripe.com/oauth/token' => Http::response(['access_token' => 'sk_test_connected', 'stripe_publishable_key' => 'pk_test_c', 'stripe_user_id' => 'acct_9', 'livemode' => false]),
        'api.stripe.com/v1/account' => Http::response(['id' => 'acct_9', 'email' => 'owner@boutique.ma']),
    ]);
    $this->actingAs(owner());

    $this->get(route('admin.settings.payments.connect', ['provider' => 'stripe', 'popup' => 1]))->assertRedirect();
    $this->get(route('admin.settings.payments.callback', ['provider' => 'stripe', 'state' => session('payment_connect.state'), 'code' => 'ac_1']))
        ->assertOk()->assertSee('Stripe connecté')->assertSee('window.close()', false)->assertSee('integration-connected', false)
        ->assertSessionHas('toast');
    expect(PaymentProvider::for('stripe')->isConnected())->toBeTrue();

    // Refused in the popup: same page, with the error.
    $this->get(route('admin.settings.payments.connect', ['provider' => 'stripe', 'popup' => 1]));
    $this->get(route('admin.settings.payments.callback', ['provider' => 'stripe', 'state' => session('payment_connect.state'), 'error' => 'access_denied']))
        ->assertOk()->assertSee('Connexion annulée sur Stripe.')->assertSessionHas('toast_error');
});

test('without the platform app, the button opens the gateway keys page to sign in and copy them', function () {
    $this->actingAs(owner());

    Livewire::test(Edit::class, ['provider' => 'stripe'])
        ->assertSee('Se connecter avec Stripe')->assertSee('https://dashboard.stripe.com/test/apikeys')
        ->set('mode', 'live')->assertSee('https://dashboard.stripe.com/apikeys');
    Livewire::test(Edit::class, ['provider' => 'paypal'])
        ->assertSee('Se connecter avec PayPal')->assertSee('https://developer.paypal.com/dashboard/applications/sandbox');
    Livewire::test(Edit::class, ['provider' => 'payzone'])->assertDontSee('Se connecter avec');

    $this->get(route('admin.settings.payments.connect', 'stripe'))->assertNotFound();
});
