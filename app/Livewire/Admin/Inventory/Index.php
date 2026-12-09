<?php

namespace App\Livewire\Admin\Inventory;

use App\Actions\AdjustStock;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Stock')]
class Index extends Component
{
    use WithPagination;

    public const FILTERS = ['' => 'Tout', 'low' => 'Stock faible (≤ 5)', 'out' => 'En rupture'];

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $filter = '';

    #[Locked]
    public ?int $historyVariantId = null;

    public function mount(): void
    {
        $this->authorize('products');
    }

    public function updating(string $name): void
    {
        if (in_array($name, ['search', 'filter'], true)) {
            $this->resetPage();
        }
    }

    public function setStock(int $variantId, mixed $quantity, AdjustStock $adjustStock): void
    {
        $this->authorize('products');

        validator(['quantity' => $quantity], ['quantity' => ['required', 'integer', 'min:-99999', 'max:999999']])->validate();

        $variant = ProductVariant::findOrFail($variantId);
        $adjustStock->set($variant, (int) $quantity);

        $this->dispatch('toast', message: 'Stock mis à jour');
    }

    public function showHistory(int $variantId): void
    {
        $this->authorize('products');
        $this->historyVariantId = ProductVariant::findOrFail($variantId)->id;
        $this->dispatch('open-modal', name: 'history');
    }

    #[Computed]
    public function history()
    {
        return $this->historyVariantId
            ? InventoryMovement::with('user:id,name')->where('variant_id', $this->historyVariantId)->latest('id')->limit(50)->get()
            : collect();
    }

    public function render(): View
    {
        $term = '%'.str_replace(['%', '_'], ['\%', '\_'], Str::limit(trim($this->search), 100, '')).'%';

        return view('livewire.admin.inventory.index', [
            'variants' => ProductVariant::query()
                ->with(['product:id,title', 'product.featuredImage', 'image'])
                ->whereHas('product')
                ->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($q) => $q->where('sku', 'like', $term)
                    ->orWhereHas('product', fn ($p) => $p->where('title', 'like', $term))))
                ->when($this->filter === 'low', fn ($q) => $q->where('track_inventory', true)->whereBetween('stock', [1, 5]))
                ->when($this->filter === 'out', fn ($q) => $q->where('track_inventory', true)->where('stock', '<=', 0))
                ->orderBy('product_id')->orderBy('position')
                ->paginate(50),
        ]);
    }
}
