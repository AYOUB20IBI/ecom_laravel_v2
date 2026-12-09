<?php

namespace App\Livewire\Admin\Settings;

use App\Models\ActivityLog;
use App\Models\Setting;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Paramètres — Taxes')]
class Taxes extends Component
{
    public string $rate = '20';

    public bool $pricesIncludeTax = true;

    public function mount(): void
    {
        $this->authorize('settings');

        $taxes = Setting::group('taxes');
        $this->rate = (string) $taxes['rate'];
        $this->pricesIncludeTax = (bool) $taxes['prices_include_tax'];
    }

    public function save(): void
    {
        $this->authorize('settings');

        $this->validate([
            'rate' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'pricesIncludeTax' => ['boolean'],
        ]);

        $value = ['rate' => round((float) $this->rate, 2), 'prices_include_tax' => $this->pricesIncludeTax];
        Setting::put('taxes', $value);
        ActivityLog::record('settings.taxes_updated', null, $value);

        $this->dispatch('toast', message: 'Taxes enregistrées');
    }

    public function render(): View
    {
        return view('livewire.admin.settings.taxes');
    }
}
