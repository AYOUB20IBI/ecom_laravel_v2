<?php

namespace App\Livewire\Admin\DraftOrders;

use App\Actions\CalculateTotals;
use App\Models\Discount;
use App\Models\DraftOrder;
use App\Models\ProductVariant;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Commandes brouillons')]
class Index extends Component
{
    use WithPagination;

    public const TABS = ['open' => 'Ouverts', 'completed' => 'Terminés', 'all' => 'Tous'];

    #[Url]
    public string $tab = 'open';

    #[Url(as: 'q')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize('orders');
    }

    public function updating(string $name): void
    {
        if (in_array($name, ['tab', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $this->validate(['search' => ['nullable', 'string', 'max:100']]);
        $tab = array_key_exists($this->tab, self::TABS) ? $this->tab : 'open';
        $term = trim($this->search);

        $drafts = DraftOrder::query()
            ->with(['customer:id,first_name,last_name,email', 'order:id,number'])
            ->when($tab !== 'all', fn (Builder $q) => $q->where('status', $tab))
            ->when($term !== '', function (Builder $q) use ($term) {
                $id = (int) ltrim($term, '#Dd');
                $q->where(fn (Builder $w) => $w
                    ->when($id > 0, fn ($x) => $x->orWhere('id', $id))
                    ->orWhere('email', 'like', '%'.$term.'%')
                    ->orWhereHas('customer', fn ($c) => $c->where('first_name', 'like', '%'.$term.'%')->orWhere('last_name', 'like', '%'.$term.'%')));
            })
            ->latest('updated_at')
            ->paginate(25);

        // Totals of open drafts, with variants and discounts loaded once for the whole page.
        $open = $drafts->getCollection()->filter->isOpen();
        $variants = ProductVariant::query()->whereIn('id', $open->flatMap(fn ($d) => collect($d->items)->pluck('variant_id'))->unique())->get()->keyBy('id');
        $discounts = Discount::query()->whereIn('code', $open->pluck('discount_code')->filter()->unique())->get()->keyBy('code');
        $calculator = new CalculateTotals;
        $totals = $drafts->getCollection()->mapWithKeys(fn (DraftOrder $d) => [
            $d->id => $d->isOpen() ? $d->totals($d->lines($variants), $discounts->get((string) $d->discount_code), $calculator)['total'] : null,
        ]);

        return view('livewire.admin.draft-orders.index', [
            'drafts' => $drafts,
            'totals' => $totals,
            'hasAny' => DraftOrder::query()->exists(),
            'currentTab' => $tab,
        ]);
    }
}
