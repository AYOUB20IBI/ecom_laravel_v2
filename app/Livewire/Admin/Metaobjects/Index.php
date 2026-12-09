<?php

namespace App\Livewire\Admin\Metaobjects;

use App\Models\MetaobjectDefinition;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Métaobjets')]
class Index extends Component
{
    public function mount(): void
    {
        $this->authorize('content');
    }

    public function render(): View
    {
        return view('livewire.admin.metaobjects.index', [
            'definitions' => MetaobjectDefinition::query()->withCount('entries')->withMax('entries', 'updated_at')->orderBy('name')->get(),
            'canManage' => auth()->user()->can('settings'),
        ]);
    }
}
