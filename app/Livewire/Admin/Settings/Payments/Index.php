<?php

namespace App\Livewire\Admin\Settings\Payments;

use App\Models\ActivityLog;
use App\Models\PaymentProvider;
use App\Payments\Gateways;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Paramètres › Paiements: cash on delivery and the online gateways, each turned on or off. */
#[Title('Paramètres — Paiements')]
class Index extends Component
{
    public function mount(): void
    {
        $this->authorize('settings');
    }

    public function toggle(string $provider): void
    {
        $this->authorize('settings');
        $method = PaymentProvider::for($provider);
        if (! $method->is_active && ! $method->isConnected()) {
            $this->dispatch('toast', message: 'Connectez d\'abord '.$method->label().'.', tone: 'critical');

            return;
        }
        if ($method->is_active && $method->isCashOnDelivery() && ! PaymentProvider::query()->activeOnline()->exists()) {
            $this->dispatch('toast', message: 'Gardez au moins un moyen de paiement actif.', tone: 'critical');

            return;
        }

        $method->update(['is_active' => ! $method->is_active]);
        ActivityLog::record($method->is_active ? 'payment_provider.enabled' : 'payment_provider.disabled', $method, ['provider' => $provider]);
        $this->dispatch('toast', message: $method->label().($method->is_active ? ' activé' : ' désactivé'));
    }

    public function render(): View
    {
        $methods = collect(array_keys(Gateways::ALL))->mapWithKeys(fn ($key) => [$key => PaymentProvider::for($key)]);

        return view('livewire.admin.settings.payments.index', ['methods' => $methods]);
    }
}
