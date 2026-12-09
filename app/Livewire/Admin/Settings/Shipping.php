<?php

namespace App\Livewire\Admin\Settings;

use App\Models\ActivityLog;
use App\Models\ShippingRate;
use App\Models\ShippingZone;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Paramètres — Expédition et livraison')]
class Shipping extends Component
{
    // Zone modal
    #[Locked]
    public ?int $zoneId = null;

    public string $zoneName = '';

    public string $zoneCountries = 'MA';

    public string $zoneCities = '';

    // Rate modal
    #[Locked]
    public ?int $rateId = null;

    #[Locked]
    public ?int $rateZoneId = null;

    public string $rateName = '';

    public string $ratePrice = '0';

    public string $rateMinSubtotal = '';

    public string $rateMaxWeight = '';

    public function mount(): void
    {
        $this->authorize('settings');
    }

    public function editZone(?int $id = null): void
    {
        $this->authorize('settings');
        $this->resetValidation();
        $zone = $id ? ShippingZone::findOrFail($id) : null;

        $this->zoneId = $zone?->id;
        $this->zoneName = $zone->name ?? '';
        $this->zoneCountries = $zone ? implode(', ', $zone->countries) : 'MA';
        $this->zoneCities = $zone ? implode(', ', $zone->cities ?? []) : '';

        $this->dispatch('open-modal', name: 'zone');
    }

    public function saveZone(): void
    {
        $this->authorize('settings');

        $this->validate([
            'zoneName' => ['required', 'string', 'max:120'],
            'zoneCountries' => ['required', 'string', 'max:500', 'regex:/^\s*[A-Za-z]{2}(\s*,\s*[A-Za-z]{2})*\s*$/'],
            'zoneCities' => ['nullable', 'string', 'max:5000'],
        ], ['zoneCountries.regex' => 'Saisissez des codes pays à 2 lettres séparés par des virgules (ex. : MA, FR).']);

        $countries = collect(explode(',', $this->zoneCountries))->map(fn ($c) => strtoupper(trim($c)))->filter()->unique()->values()->all();
        $cities = collect(explode(',', $this->zoneCities))->map(fn ($c) => Str::limit(trim($c), 80, ''))->filter()->unique()->take(300)->values()->all();

        $zone = $this->zoneId ? ShippingZone::findOrFail($this->zoneId) : new ShippingZone;
        $zone->fill(['name' => trim($this->zoneName), 'countries' => $countries, 'cities' => $cities ?: null])->save();
        ActivityLog::record($zone->wasRecentlyCreated ? 'shipping.zone_created' : 'shipping.zone_updated', $zone, ['countries' => $countries]);

        $this->dispatch('close-modal', name: 'zone');
        $this->dispatch('toast', message: 'Zone enregistrée');
    }

    public function deleteZone(int $id): void
    {
        $this->authorize('settings');
        $zone = ShippingZone::findOrFail($id);
        ActivityLog::record('shipping.zone_deleted', $zone, ['name' => $zone->name]);
        $zone->delete();

        $this->dispatch('toast', message: 'Zone supprimée');
    }

    public function editRate(int $zoneId, ?int $id = null): void
    {
        $this->authorize('settings');
        $this->resetValidation();
        $zone = ShippingZone::findOrFail($zoneId);
        $rate = $id ? $zone->rates()->findOrFail($id) : null;

        $this->rateZoneId = $zone->id;
        $this->rateId = $rate?->id;
        $this->rateName = $rate->name ?? 'Livraison standard';
        $this->ratePrice = $rate ? Money::toDecimal($rate->price) : '0';
        $this->rateMinSubtotal = $rate?->min_subtotal !== null ? Money::toDecimal($rate->min_subtotal) : '';
        $this->rateMaxWeight = (string) ($rate?->max_weight_grams ?? '');

        $this->dispatch('open-modal', name: 'rate');
    }

    public function saveRate(): void
    {
        $this->authorize('settings');

        $this->validate([
            'rateName' => ['required', 'string', 'max:120'],
            'ratePrice' => Money::rule(),
            'rateMinSubtotal' => Money::rule(nullable: true),
            'rateMaxWeight' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ]);

        $zone = ShippingZone::findOrFail($this->rateZoneId);
        $rate = $this->rateId ? $zone->rates()->findOrFail($this->rateId) : new ShippingRate(['zone_id' => $zone->id]);
        $rate->fill([
            'name' => trim($this->rateName),
            'price' => Money::toCents($this->ratePrice),
            'min_subtotal' => $this->rateMinSubtotal === '' ? null : Money::toCents($this->rateMinSubtotal),
            'max_weight_grams' => $this->rateMaxWeight === '' ? null : (int) $this->rateMaxWeight,
        ])->save();
        ActivityLog::record($rate->wasRecentlyCreated ? 'shipping.rate_created' : 'shipping.rate_updated', $rate, ['price' => $rate->price]);

        $this->dispatch('close-modal', name: 'rate');
        $this->dispatch('toast', message: 'Tarif enregistré');
    }

    public function deleteRate(int $id): void
    {
        $this->authorize('settings');
        $rate = ShippingRate::findOrFail($id);
        ActivityLog::record('shipping.rate_deleted', $rate, ['name' => $rate->name]);
        $rate->delete();

        $this->dispatch('toast', message: 'Tarif supprimé');
    }

    public function render(): View
    {
        return view('livewire.admin.settings.shipping', [
            'zones' => ShippingZone::query()->with('rates')->orderBy('name')->get(),
        ]);
    }
}
