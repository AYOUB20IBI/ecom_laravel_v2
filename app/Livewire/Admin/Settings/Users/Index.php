<?php

namespace App\Livewire\Admin\Settings\Users;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Utilisateurs et autorisations')]
class Index extends Component
{
    use WithPagination;

    public function mount(): void
    {
        $this->authorize('settings');
    }

    public function render(): View
    {
        return view('livewire.admin.settings.users.index', [
            'owner' => User::query()->where('is_owner', true)->first(),
            'staff' => User::query()->where('is_owner', false)->orderBy('name')->paginate(50),
        ]);
    }
}
