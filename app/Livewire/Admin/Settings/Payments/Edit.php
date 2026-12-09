<?php

namespace App\Livewire\Admin\Settings\Payments;

use App\Models\ActivityLog;
use App\Models\PaymentProvider;
use App\Payments\Gateways;
use App\Payments\Gateways\PayPal;
use App\Payments\PaymentException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Configure one payment method: « Se connecter avec … » or the keys typed by hand, test or live
 * mode, on / off. Saved keys are checked with the gateway; secret ones are never shown again.
 */
class Edit extends Component
{
    #[Locked]
    public string $provider = '';

    public string $mode = 'test';

    /** @var array<string, string> typed keys; a secret left empty keeps the saved one */
    public array $credentials = [];

    // Paiement à la livraison
    public string $instructions = '';

    public string $details = '';

    // PayPal: conversion when the store currency is not taken by PayPal
    public string $paypalCurrency = 'EUR';

    public string $paypalRate = '';

    public ?string $verifyError = null;

    public function mount(string $provider): void
    {
        $this->authorize('settings');
        $this->provider = $provider;
        $method = PaymentProvider::for($provider);

        $this->mode = $method->mode === 'live' ? 'live' : 'test';
        foreach ($this->fields() as $field => [, $secret]) {
            $this->credentials[$field] = $secret || $method->connection === 'oauth' ? '' : (string) $method->credential($field);
        }
        $this->instructions = (string) $method->setting('instructions', '');
        $this->details = (string) $method->setting('details', '');
        $this->paypalCurrency = (string) $method->setting('currency', 'EUR');
        $this->paypalRate = (string) $method->setting('rate', '');
    }

    #[Computed]
    public function method(): PaymentProvider
    {
        return PaymentProvider::for($this->provider);
    }

    /** @return array<string, array{0: string, 1: bool, 2: string}> */
    private function fields(): array
    {
        return Gateways::make($this->provider)?->credentialFields() ?? [];
    }

    protected function rules(): array
    {
        $rules = [
            'mode' => ['required', Rule::in(['test', 'live'])],
            'credentials' => ['array'],
            'instructions' => ['nullable', 'string', 'max:1000'],
            'details' => ['nullable', 'string', 'max:255'],
        ];
        foreach ($this->fields() as $field => [, $secret]) {
            $rules['credentials.'.$field] = $field === 'paywall_url'
                ? ['nullable', 'string', 'max:500', 'url', 'starts_with:https://']
                : ['nullable', 'string', 'max:'.($secret ? 500 : 255), 'not_regex:/\s/'];
        }
        if ($this->provider === 'paypal' && ! in_array(Gateways::storeCurrency(), ['EUR', 'USD', 'GBP', 'CAD'], true)) {
            $rules['paypalCurrency'] = ['required', Rule::in(array_keys(PayPal::CURRENCIES))];
            $rules['paypalRate'] = ['required', 'regex:/^(?!0+([.,]0+)?$)\d{1,6}([.,]\d{1,6})?$/'];
        }

        return $rules;
    }

    protected function messages(): array
    {
        return [
            'credentials.*.not_regex' => 'Sans espace.',
            'paypalRate.regex' => 'Un nombre plus grand que 0, par ex. 0.092.',
            'paypalRate.required' => 'Indiquez le taux de conversion.',
        ];
    }

    public function save(): void
    {
        $this->authorize('settings');
        $this->validate();
        $method = $this->method;

        if ($method->isCashOnDelivery()) {
            $method->update(['settings' => ['instructions' => trim($this->instructions), 'details' => trim($this->details)]]);
            ActivityLog::record('payment_provider.updated', $method, ['provider' => 'cod']);
            $this->dispatch('toast', message: 'Paiement à la livraison enregistré');

            return;
        }

        $settings = $method->settings ?? [];
        if ($this->provider === 'paypal') {
            $settings = [...$settings, 'currency' => $this->paypalCurrency, 'rate' => str_replace(',', '.', trim($this->paypalRate))];
        }

        // Typed keys (empty secret = keep). A connection made with the button is kept unless keys are typed.
        $typed = array_filter(array_map(fn ($v) => trim((string) $v), $this->credentials), fn ($v) => $v !== '');
        $credentials = $method->credentials ?? [];
        $connection = $method->connection;
        if ($typed !== [] && ($method->connection !== 'oauth' || array_intersect_key($typed, array_filter($this->fields(), fn ($f) => $f[1])))) {
            if ($method->connection === 'oauth') {
                $credentials = [];
            }
            foreach ($this->fields() as $field => [, $secret]) {
                if (array_key_exists($field, $typed)) {
                    $credentials[$field] = $typed[$field];
                } elseif (! $secret) {
                    unset($credentials[$field]); // non-secret field emptied
                }
            }
            $connection = 'manual';
        }

        $changed = $credentials !== ($method->credentials ?? []) || $this->mode !== $method->mode || $connection !== $method->connection;
        $method->fill(['mode' => $this->mode, 'credentials' => $credentials ?: null, 'connection' => $credentials ? $connection : null, 'settings' => $settings]);
        if ($changed) {
            $method->fill(['verified_at' => null, 'account_name' => null]);
        }
        $method->save();
        ActivityLog::record('payment_provider.updated', $method, ['provider' => $this->provider, 'mode' => $this->mode, 'keys_changed' => $changed]);

        $this->resetSecrets();
        unset($this->method);
        if ($changed || ! $method->verified_at) {
            $this->verify();
        } else {
            $this->dispatch('toast', message: $method->label().' enregistré');
        }
    }

    /** Checks the saved keys with the gateway. */
    public function verify(): void
    {
        $this->authorize('settings');
        $this->verifyError = null;
        $method = $this->method;
        if (empty($method->credentials)) {
            $this->verifyError = 'Connectez votre compte ou saisissez vos clés.';

            return;
        }
        if (RateLimiter::tooManyAttempts('payment-verify:'.auth()->id(), 10)) {
            $this->verifyError = 'Trop d\'essais. Réessayez dans une minute.';

            return;
        }
        RateLimiter::hit('payment-verify:'.auth()->id(), 60);

        try {
            $account = $method->gateway()->verify($method);
            $method->update(['verified_at' => now(), 'account_name' => mb_substr($account, 0, 190), 'user_id' => auth()->id()]);
            ActivityLog::record('payment_provider.verified', $method, ['provider' => $this->provider, 'mode' => $method->mode]);
            $this->dispatch('toast', message: $method->label().' connecté');
        } catch (PaymentException $e) {
            $method->update(['verified_at' => null, 'is_active' => false]);
            $this->verifyError = $e->getMessage();
        }
        unset($this->method);
    }

    public function toggleActive(): void
    {
        $this->authorize('settings');
        $method = $this->method;
        if (! $method->is_active && ! $method->isConnected()) {
            $this->dispatch('toast', message: 'Connectez d\'abord '.$method->label().'.', tone: 'critical');

            return;
        }
        $method->update(['is_active' => ! $method->is_active]);
        ActivityLog::record($method->is_active ? 'payment_provider.enabled' : 'payment_provider.disabled', $method, ['provider' => $this->provider]);
        unset($this->method);
        $this->dispatch('toast', message: $method->label().($method->is_active ? ' activé' : ' désactivé'));
    }

    public function disconnect(): void
    {
        $this->authorize('settings');
        $method = $this->method;
        $method->update(['credentials' => null, 'connection' => null, 'verified_at' => null, 'account_name' => null, 'is_active' => false]);
        ActivityLog::record('payment_provider.disconnected', $method, ['provider' => $this->provider]);
        $this->credentials = array_map(fn () => '', $this->credentials);
        unset($this->method);
        $this->dispatch('toast', message: $method->label().' déconnecté');
    }

    /**
     * The « Se connecter avec … » popup: the real authorization when the platform app is set up,
     * otherwise the gateway's own keys page (the owner signs in there and copies the keys).
     */
    private function loginUrl(bool $oauth): ?string
    {
        if ($oauth) {
            return route('admin.settings.payments.connect', ['provider' => $this->provider, 'popup' => 1]);
        }

        return match ($this->provider) {
            'stripe' => $this->mode === 'live' ? 'https://dashboard.stripe.com/apikeys' : 'https://dashboard.stripe.com/test/apikeys',
            'paypal' => 'https://developer.paypal.com/dashboard/applications/'.($this->mode === 'live' ? 'live' : 'sandbox'),
            default => null,
        };
    }

    private function resetSecrets(): void
    {
        foreach ($this->fields() as $field => [, $secret]) {
            if ($secret) {
                $this->credentials[$field] = '';
            }
        }
    }

    public function render(): View
    {
        $method = $this->method;
        $gateway = $method->gateway();

        return view('livewire.admin.settings.payments.edit', [
            'method' => $method,
            'fields' => $this->fields(),
            'description' => Gateways::ALL[$this->provider][1],
            'oauth' => $oauth = $gateway?->supportsOAuth() ?? false,
            'loginUrl' => $this->loginUrl($oauth),
            'webhookUrl' => $gateway ? route('payments.webhook', $this->provider) : null,
            'needsRate' => $this->provider === 'paypal' && ! in_array(Gateways::storeCurrency(), ['EUR', 'USD', 'GBP', 'CAD'], true),
            'storeCurrency' => Gateways::storeCurrency(),
        ])->title('Paiements — '.$method->label());
    }
}
