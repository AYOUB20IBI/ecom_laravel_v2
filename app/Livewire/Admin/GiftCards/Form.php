<?php

namespace App\Livewire\Admin\GiftCards;

use App\Actions\GiftCards\AdjustGiftCard;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\GiftCard;
use App\Support\EmailTemplates;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Create a gift card (code shown once) or manage one: balance, expiry, customer, disable. */
class Form extends Component
{
    #[Locked]
    public ?int $giftCardId = null;

    public string $code = '';

    public string $initialValue = '';

    public string $customerEmail = '';

    public string $expiresOn = '';

    public string $note = '';

    public bool $sendEmail = true;

    // Ajuster le solde
    public string $adjustDirection = 'credit'; // credit | debit

    public string $adjustAmount = '';

    public string $adjustNote = '';

    public function mount(?GiftCard $giftCard = null): void
    {
        $this->authorize('discounts');

        if ($giftCard?->exists) {
            $this->giftCardId = $giftCard->id;
            $giftCard->loadMissing('customer:id,email');
            $this->customerEmail = (string) $giftCard->customer?->email;
            $this->expiresOn = $giftCard->expires_on?->format('Y-m-d') ?? '';
            $this->note = (string) $giftCard->note;
        } else {
            $this->code = GiftCard::format(GiftCard::generateCode());
        }
    }

    #[Computed]
    public function card(): ?GiftCard
    {
        return $this->giftCardId
            ? GiftCard::query()->with(['customer', 'transactions' => fn ($q) => $q->with(['user:id,name', 'order:id,number'])->limit(100)])->findOrFail($this->giftCardId)
            : null;
    }

    public function generate(): void
    {
        $this->code = GiftCard::format(GiftCard::generateCode());
    }

    private function customerId(): ?int
    {
        $email = Str::lower(trim($this->customerEmail));
        if ($email === '') {
            return null;
        }
        $id = Customer::query()->where('email', $email)->value('id');
        if (! $id) {
            $this->addError('customerEmail', 'Aucun client avec cet e-mail.');
        }

        return $id;
    }

    public function save(AdjustGiftCard $cards): void
    {
        $this->authorize('discounts');
        $this->validate([
            'code' => $this->giftCardId ? ['nullable'] : ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9 -]+$/'],
            'initialValue' => $this->giftCardId ? ['nullable'] : Money::rule(),
            'customerEmail' => ['nullable', 'email', 'max:190'],
            'expiresOn' => ['nullable', 'date_format:Y-m-d', $this->giftCardId ? 'date' : 'after_or_equal:today'],
            'note' => ['nullable', 'string', 'max:1000'],
            'sendEmail' => ['boolean'],
        ], ['code.regex' => 'Utilisez uniquement des lettres et des chiffres.']);

        $customerId = $this->customerId();
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        if ($this->giftCardId) {
            $card = $this->card;
            $card->update(['customer_id' => $customerId, 'expires_on' => $this->expiresOn ?: null, 'note' => trim($this->note) ?: null]);
            if ($card->wasChanged()) {
                ActivityLog::record('gift_card.updated', $card, $card->getChanges());
            }
            unset($this->card);
            $this->dispatch('toast', message: 'Carte cadeau enregistrée');

            return;
        }

        [$card, $code] = $cards->issue(Money::toCents($this->initialValue), $customerId, $this->expiresOn ?: null, trim($this->note), $this->code);

        $customer = $customerId ? Customer::find($customerId) : null;
        if ($this->sendEmail && $customer) {
            EmailTemplates::sendToCustomer('gift_card_issued', $customer->email, [
                'prenom' => (string) $customer->first_name, 'nom' => (string) $customer->last_name,
                'code_carte' => GiftCard::format($code), 'montant' => Money::format($card->initial_value),
                'expiration' => $card->expires_on?->translatedFormat('j F Y') ?? 'sans limite',
            ], url('/'));
        }

        // The full code is shown once, on the next page.
        session()->flash('gift_card_code', GiftCard::format($code));
        session()->flash('toast', 'Carte cadeau créée');
        $this->redirectRoute('admin.gift-cards.edit', $card, navigate: true);
    }

    public function adjust(AdjustGiftCard $cards): void
    {
        $this->authorize('discounts');
        $this->validate([
            'adjustDirection' => ['required', Rule::in(['credit', 'debit'])],
            'adjustAmount' => Money::rule(),
            'adjustNote' => ['nullable', 'string', 'max:255'],
        ]);

        $amount = Money::toCents($this->adjustAmount) * ($this->adjustDirection === 'debit' ? -1 : 1);
        $cards->adjust($this->card, $amount, trim($this->adjustNote));
        $this->reset('adjustAmount', 'adjustNote');
        unset($this->card);

        $this->dispatch('close-modal', name: 'adjust-balance');
        $this->dispatch('toast', message: 'Solde mis à jour');
    }

    public function toggleDisabled(): void
    {
        $this->authorize('discounts');
        $card = $this->card;
        $disable = $card->disabled_at === null;
        $card->update(['disabled_at' => $disable ? now() : null]);
        ActivityLog::record($disable ? 'gift_card.disabled' : 'gift_card.enabled', $card);
        unset($this->card);

        $this->dispatch('toast', message: $disable ? 'Carte cadeau désactivée' : 'Carte cadeau réactivée');
    }

    public function render(): View
    {
        return view('livewire.admin.gift-cards.form', [
            'card' => $this->card,
            'newCode' => session('gift_card_code'),
        ])->title($this->giftCardId ? 'Carte cadeau •••• '.$this->card->last_characters : 'Créer une carte cadeau');
    }
}
