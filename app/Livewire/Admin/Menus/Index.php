<?php

namespace App\Livewire\Admin\Menus;

use App\Models\Menu;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Menus')]
class Index extends Component
{
    public function mount(): void
    {
        $this->authorize('content');
    }

    public function render(): View
    {
        return view('livewire.admin.menus.index', [
            'menus' => Menu::orderBy('id')->get(),
        ]);
    }
}
