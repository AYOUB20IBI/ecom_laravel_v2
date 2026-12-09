<?php

namespace App\Livewire\Admin\Settings;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Support\ImageUploader;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Title('Paramètres — Général')]
class General extends Component
{
    use WithFileUploads;

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $address = '';

    public string $currency = 'MAD';

    public ?string $logoPath = null;

    public $logo = null;

    /** Square icon shown in the admin sidebar and mobile header (falls back to the logo). */
    public ?string $iconPath = null;

    public $icon = null;

    public const CURRENCIES = ['MAD' => 'Dirham marocain (MAD)', 'EUR' => 'Euro (EUR)', 'USD' => 'Dollar US (USD)'];

    public function mount(): void
    {
        $this->authorize('settings');

        $store = Setting::group('store');
        $this->name = (string) $store['name'];
        $this->email = (string) $store['email'];
        $this->phone = (string) $store['phone'];
        $this->address = (string) $store['address'];
        $this->currency = (string) $store['currency'];
        $this->logoPath = $store['logo'];
        $this->iconPath = $store['icon'] ?? null;
    }

    public function save(): void
    {
        $this->authorize('settings');

        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'currency' => ['required', 'in:'.implode(',', array_keys(self::CURRENCIES))],
            'logo' => ['nullable', ...ImageUploader::rules(2048)],
            'icon' => ['nullable', ...ImageUploader::rules(1024)],
        ]);

        if ($this->logo) {
            $old = $this->logoPath;
            $this->logoPath = ImageUploader::store($this->logo, 'logos', 600)['path'];
            $this->logo = null;

            if ($old) {
                Storage::disk('public')->delete($old);
            }
        }

        if ($this->icon) {
            $old = $this->iconPath;
            $this->iconPath = ImageUploader::store($this->icon, 'logos', 256)['path'];
            $this->icon = null;

            if ($old) {
                Storage::disk('public')->delete($old);
            }
        }

        $value = [
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? '',
            'address' => $data['address'] ?? '',
            'currency' => $data['currency'],
            'logo' => $this->logoPath,
            'icon' => $this->iconPath,
        ];

        Setting::put('store', array_replace(Setting::group('store'), $value));
        ActivityLog::record('settings.store_updated', null, $value);

        $this->dispatch('toast', message: 'Paramètres enregistrés');
    }

    public function removeLogo(): void
    {
        $this->authorize('settings');

        if ($this->logoPath) {
            Storage::disk('public')->delete($this->logoPath);
            $this->logoPath = null;
            Setting::put('store', array_replace(Setting::group('store'), ['logo' => null]));
        }
    }

    public function removeIcon(): void
    {
        $this->authorize('settings');

        if ($this->iconPath) {
            Storage::disk('public')->delete($this->iconPath);
            $this->iconPath = null;
            Setting::put('store', array_replace(Setting::group('store'), ['icon' => null]));
        }
    }

    public function render(): View
    {
        return view('livewire.admin.settings.general');
    }
}
