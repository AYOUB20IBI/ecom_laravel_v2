<?php

namespace App\Livewire\Admin\Returns;

use App\Models\OrderReturn;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Retours')]
class Index extends Component
{
    use WithPagination;

    public const TABS = ['open' => 'En cours', 'requested' => 'Demandés', 'received' => 'Reçus', 'closed' => 'Clôturés', 'all' => 'Tous'];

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

        $returns = OrderReturn::query()
            ->with(['order:id,number,email,shipping_address', 'exchangeOrder:id,number'])
            ->when($tab === 'open', fn (Builder $q) => $q->whereIn('status', ['requested', 'received']))
            ->when(! in_array($tab, ['open', 'all'], true), fn (Builder $q) => $q->where('status', $tab))
            ->when($term !== '', function (Builder $q) use ($term) {
                $number = (int) ltrim($term, '#');
                $q->whereHas('order', fn (Builder $o) => $o->where(fn (Builder $w) => $w
                    ->when($number > 0, fn ($x) => $x->orWhere('number', $number))
                    ->orWhere('email', 'like', '%'.$term.'%')));
            })
            ->latest('id')
            ->paginate(25);

        return view('livewire.admin.returns.index', [
            'returns' => $returns,
            'hasAny' => OrderReturn::query()->exists(),
            'currentTab' => $tab,
        ]);
    }
}
