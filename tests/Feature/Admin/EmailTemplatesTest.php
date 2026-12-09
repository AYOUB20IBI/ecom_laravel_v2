<?php

use App\Livewire\Admin\Settings\EmailTemplateForm;
use App\Models\ActivityLog;
use App\Models\EmailTemplate;
use App\Models\Order;
use App\Models\Setting;
use App\Notifications\EmailTemplateTest;
use App\Notifications\OrderShipped;
use App\Support\EmailTemplates;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

test('a customer e-mail template can be edited, previewed, tested and reset', function () {
    Notification::fake();
    $owner = owner();

    $this->actingAs($owner)->get(route('admin.settings.email-templates.edit', 'shipping_confirmation'))
        ->assertOk()->assertSee('Confirmation d')->assertSee('Par défaut');

    Livewire::actingAs($owner)->test(EmailTemplateForm::class, ['key' => 'shipping_confirmation'])
        ->set('subject', 'Votre colis {{ commande }} arrive !')
        ->set('body', "Salut, le colis {{ commande }} est parti.\n\nSuivi : {{ suivi }}")
        ->set('buttonLabel', 'Où est mon colis ?')
        ->assertSee('Votre colis #1024 arrive !') // preview with example values
        ->call('save')
        ->assertHasNoErrors()
        ->call('sendTest');

    expect(EmailTemplate::where('key', 'shipping_confirmation')->value('subject'))->toBe('Votre colis {{ commande }} arrive !')
        ->and(ActivityLog::where('action', 'email_template.updated')->count())->toBe(1);
    Notification::assertSentTo($owner, EmailTemplateTest::class);

    Livewire::actingAs($owner)->test(EmailTemplateForm::class, ['key' => 'shipping_confirmation'])
        ->call('resetToDefault')
        ->assertSet('subject', 'Votre commande {{ commande }} est en route');
    expect(EmailTemplate::count())->toBe(0);
});

test('the real e-mail uses the customized template with the order values', function () {
    Setting::put('store', [...Setting::group('store'), 'name' => 'Dar Atlas']);
    EmailTemplate::create(['key' => 'shipping_confirmation', 'subject' => 'Colis {{ commande }} pour {{ prenom }}', 'body' => 'Suivi : {{ suivi }} — {{ inconnue }}fin', 'button_label' => 'Suivre']);
    $order = Order::create([
        'email' => 'nora@exemple.ma', 'subtotal' => 10000, 'shipping_title' => 'Standard', 'shipping_total' => 0, 'tax_total' => 0, 'total' => 10000,
        'tracking_number' => 'MA42', 'tracking_url' => 'https://suivi.exemple.ma/MA42',
        'shipping_address' => ['first_name' => 'Nora', 'last_name' => 'B', 'address1' => '1 rue', 'city' => 'Agadir', 'country' => 'MA'],
    ]);

    $mail = (new OrderShipped($order))->toMail($order);

    expect($mail->subject)->toBe('Colis '.$order->name().' pour Nora')
        ->and($mail->introLines)->toBe(['Suivi : MA42 — fin'])
        ->and($mail->actionText)->toBe('Suivre')
        ->and($mail->actionUrl)->toBe('https://suivi.exemple.ma/MA42')
        ->and($mail->salutation)->toBe('Dar Atlas');
});

test('HTML is refused, unknown templates are 404 and the settings permission is required', function () {
    Livewire::actingAs(owner())->test(EmailTemplateForm::class, ['key' => 'refund'])
        ->set('body', 'Bonjour <script>alert(1)</script>')
        ->call('save')
        ->assertHasErrors('body');
    expect(EmailTemplate::count())->toBe(0);

    $this->actingAs(owner())->get('/admin/parametres/notifications/inconnu')->assertNotFound();
    $this->actingAs(staff(['orders']))->get(route('admin.settings.email-templates.edit', 'refund'))->assertForbidden();
    expect(EmailTemplates::fill('{{ prenom }} {{ x }}', ['prenom' => 'Ali']))->toBe('Ali ');
});
