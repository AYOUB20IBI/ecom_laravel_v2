<?php

namespace App\Livewire\Admin\GiftCards;

use App\Models\GiftCard;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Cartes cadeaux')]
class Index extends Component
{
    use WithPagination;

    public const TABS = ['all' => 'Toutes', 'active' => 'Actives', 'used' => 'Épuisées', 'disabled' => 'Désactivées', 'expired' => 'Expirées'];

    #[Url]
    public string $tab = 'all';

    #[Url(as: 'q')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize('discounts');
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
        $tab = array_key_exists($this->tab, self::TABS) ? $this->tab : 'all';
        $term = trim($this->search);
        $today = today();

        $cards = GiftCard::query()
            ->with('customer:id,first_name,last_name,email')
            ->when($tab === 'active', fn (Builder $q) => $q->whereNull('disabled_at')->where('balance', '>', 0)
                ->where(fn ($w) => $w->whereNull('expires_on')->orWhere('expires_on', '>=', $today)))
            ->when($tab === 'used', fn (Builder $q) => $q->whereNull('disabled_at')->where('balance', '<=', 0))
            ->when($tab === 'disabled', fn (Builder $q) => $q->whereNotNull('disabled_at'))
            ->when($tab === 'expired', fn (Builder $q) => $q->whereNull('disabled_at')->where('expires_on', '<', $today))
            ->when($term !== '', function (Builder $q) use ($term) {
                $code = GiftCard::normalize($term);
                $q->where(fn (Builder $w) => $w
                    // Full code typed: exact match on the hash; otherwise the last 4 characters or the customer.
                    ->when(strlen($code) >= 8, fn ($x) => $x->orWhere('code_hash', GiftCard::hash($code)))
                    ->when(strlen($code) === 4, fn ($x) => $x->orWhere('last_characters', $code))
                    ->orWhereHas('customer', fn ($c) => $c->where('email', 'like', '%'.$term.'%')
                        ->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", ['%'.$term.'%'])));
            })
            ->latest('id')
            ->paginate(25);

        return view('livewire.admin.gift-cards.index', [
            'cards' => $cards,
            'hasAny' => GiftCard::query()->exists(),
            'currentTab' => $tab,
        ]);
    }
}
