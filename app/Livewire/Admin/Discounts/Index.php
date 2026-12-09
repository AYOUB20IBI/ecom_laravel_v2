<?php

namespace App\Livewire\Admin\Discounts;

use App\Models\ActivityLog;
use App\Models\Discount;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Remises')]
class Index extends Component
{
    use WithPagination;

    public const TABS = ['all' => 'Toutes', 'active' => 'Actives', 'scheduled' => 'Programmées', 'expired' => 'Expirées'];

    #[Url]
    public string $tab = 'all';

    #[Url(as: 'q')]
    public string $search = '';

    /** @var list<string> */
    public array $selected = [];

    public function mount(): void
    {
        $this->authorize('discounts');
    }

    public function updating(string $name): void
    {
        if (in_array($name, ['tab', 'search'], true)) {
            $this->resetPage();
            $this->selected = [];
        }
    }

    /** @return list<int> */
    private function selectedIds(): array
    {
        $this->validate(['selected' => ['required', 'array', 'max:100'], 'selected.*' => ['integer']]);

        return array_map('intval', $this->selected);
    }

    public function setActive(bool $active): void
    {
        $this->authorize('discounts');
        $ids = $this->selectedIds();
        Discount::whereIn('id', $ids)->update(['is_active' => $active]);
        ActivityLog::record($active ? 'discount.bulk_enabled' : 'discount.bulk_disabled', null, ['ids' => $ids]);

        $this->selected = [];
        $this->dispatch('toast', message: count($ids).' remise(s) mise(s) à jour');
    }

    public function deleteSelected(): void
    {
        $this->authorize('discounts');
        $ids = $this->selectedIds();
        Discount::whereIn('id', $ids)->delete();
        ActivityLog::record('discount.bulk_deleted', null, ['ids' => $ids]);

        $this->selected = [];
        $this->dispatch('close-modal', name: 'bulk-delete');
        $this->dispatch('toast', message: count($ids).' remise(s) supprimée(s)');
    }

    public function render(): View
    {
        $now = now();
        $term = '%'.str_replace(['%', '_'], ['\%', '\_'], Str::limit(trim($this->search), 40, '')).'%';

        $discounts = Discount::query()
            ->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($w) => $w->where('code', 'like', $term)->orWhere('title', 'like', $term)))
            ->when($this->tab === 'active', fn ($q) => $q->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now))
                ->where(fn ($q) => $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit')))
            ->when($this->tab === 'scheduled', fn ($q) => $q->where('is_active', true)->where('starts_at', '>', $now))
            ->when($this->tab === 'expired', fn ($q) => $q->where(fn ($q) => $q->where('ends_at', '<=', $now)
                ->orWhere('is_active', false)
                ->orWhere(fn ($q) => $q->whereNotNull('usage_limit')->whereColumn('used_count', '>=', 'usage_limit'))))
            ->latest('id')
            ->paginate(50);

        return view('livewire.admin.discounts.index', [
            'discounts' => $discounts,
            'pageIds' => $discounts->pluck('id')->map(fn ($id) => (string) $id)->all(),
            'hasAny' => Discount::exists(),
        ]);
    }
}
