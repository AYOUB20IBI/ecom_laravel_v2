<?php

namespace App\Livewire\Admin\Settings\Metafields;

use App\Models\MetafieldDefinition;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Paramètres — Champs méta')]
class Index extends Component
{
    public function mount(): void
    {
        $this->authorize('settings');
    }

    public function render(): View
    {
        return view('livewire.admin.settings.metafields.index', [
            'counts' => MetafieldDefinition::query()->toBase()->groupBy('owner_type')->selectRaw('owner_type, COUNT(*) as c')->pluck('c', 'owner_type'),
        ]);
    }
}
