<?php

use App\Actions\GiftCards\AdjustGiftCard;
use App\Livewire\Admin\GiftCards\Form;
use App\Livewire\Admin\GiftCards\Index;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\GiftCard;
use App\Notifications\TemplatedMail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

test('a gift card is issued: code shown once, only its hash stored, e-mail sent to the customer', function () {
    Notification::fake();
    $customer = Customer::create(['first_name' => 'Imane', 'last_name' => 'K', 'email' => 'imane@exemple.ma']);

    $form = Livewire::actingAs(staff(['discounts']))->test(Form::class)
        ->set('code', 'abcd-efgh-2345-wxyz')
        ->set('initialValue', '250')
        ->set('customerEmail', 'IMANE@exemple.ma')
        ->call('save')
        ->assertHasNoErrors();

    $card = GiftCard::sole();
    $form->assertRedirect(route('admin.gift-cards.edit', $card));
    expect($card->code_hash)->toBe(hash('sha256', 'ABCDEFGH2345WXYZ'))
        ->and($card->last_characters)->toBe('WXYZ')
        ->and($card->balance)->toBe(25000)
        ->and($card->customer_id)->toBe($customer->id)
        ->and($card->transactions()->sole()->amount)->toBe(25000)
        ->and(GiftCard::findByCode('abcd efgh 2345 wxyz')?->id)->toBe($card->id)
        ->and(session('gift_card_code'))->toBe('ABCD EFGH 2345 WXYZ');

    Notification::assertSentOnDemand(TemplatedMail::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'imane@exemple.ma'
        && str_contains(implode(' ', [...$n->toMail($notifiable)->introLines, ...$n->toMail($notifiable)->outroLines]), 'ABCD EFGH 2345 WXYZ'));

    // Searching by the full code or the last 4 characters finds it.
    Livewire::actingAs(staff(['discounts']))->test(Index::class)->set('search', 'ABCDEFGH2345WXYZ')->assertSee('WXYZ');
    Livewire::actingAs(staff(['discounts']))->test(Index::class)->set('search', 'zzzz')->assertSee('Aucune carte cadeau trouvée');
});

test('the balance is adjusted with a history and can never go below zero', function () {
    [$card] = app(AdjustGiftCard::class)->issue(10000);
    $user = staff(['discounts']);

    Livewire::actingAs($user)->test(Form::class, ['giftCard' => $card])
        ->set('adjustDirection', 'debit')->set('adjustAmount', '30')->set('adjustNote', 'Utilisée en boutique')
        ->call('adjust')->assertHasNoErrors()
        ->set('adjustDirection', 'debit')->set('adjustAmount', '80')
        ->call('adjust')->assertHasErrors('adjustAmount')
        ->set('adjustDirection', 'credit')->set('adjustAmount', '5')
        ->call('adjust')->assertHasNoErrors();

    expect($card->fresh()->balance)->toBe(7500)
        ->and($card->transactions()->count())->toBe(3)
        ->and(ActivityLog::where('action', 'gift_card.adjusted')->count())->toBe(2);

    Livewire::actingAs($user)->test(Form::class, ['giftCard' => $card])->call('toggleDisabled');
    expect($card->fresh()->statusLabel())->toBe('Désactivée');
    Livewire::actingAs($user)->test(Form::class, ['giftCard' => $card])
        ->set('adjustAmount', '5')->call('adjust')->assertHasErrors('adjustAmount');
});

test('duplicate codes, unknown customers and missing permission are refused', function () {
    app(AdjustGiftCard::class)->issue(5000, code: 'SAMECODE1234');

    Livewire::actingAs(staff(['discounts']))->test(Form::class)
        ->set('code', 'samecode1234')->set('initialValue', '50')->call('save')->assertHasErrors('code');
    Livewire::actingAs(staff(['discounts']))->test(Form::class)
        ->set('initialValue', '50')->set('customerEmail', 'personne@exemple.ma')->call('save')->assertHasErrors('customerEmail');
    expect(GiftCard::count())->toBe(1);

    $this->actingAs(staff(['orders']))->get(route('admin.gift-cards.index'))->assertForbidden();
    $this->actingAs(staff(['discounts']))->get(route('admin.gift-cards.create'))->assertOk()->assertSee('Créer une carte cadeau');
});
