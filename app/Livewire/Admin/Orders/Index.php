<?php

namespace App\Livewire\Admin\Orders;

use App\Actions\Orders\ConfirmOrder;
use App\Actions\Orders\FulfillOrder;
use App\Actions\Orders\MarkOrderPaid;
use App\Enums\ConfirmationStatus;
use App\Enums\FinancialStatus;
use App\Enums\FulfillmentStatus;
use App\Jobs\ExportOrders;
use App\Jobs\ImportOrders;
use App\Livewire\Concerns\WithDateRange;
use App\Livewire\Concerns\WithPerPage;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Support\Spreadsheet\ImportFile;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\URL as SignedUrl;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Title('Commandes')]
class Index extends Component
{
    use WithDateRange, WithFileUploads, WithPagination, WithPerPage;

    public $importFile = null;

    public const TABS = ['all' => 'Toutes', 'to_confirm' => 'À confirmer', 'unfulfilled' => 'Non traitées', 'unpaid' => 'Non payées', 'open' => 'Ouvertes', 'archived' => 'Archivées'];

    public const DATES = ['' => 'Toutes les dates', 'today' => "Aujourd'hui", '7' => '7 derniers jours', '30' => '30 derniers jours', '90' => '90 derniers jours'];

    public const SORTS = ['newest' => 'Plus récentes', 'oldest' => 'Plus anciennes', 'total_desc' => 'Total décroissant', 'total' => 'Total croissant'];

    #[Url]
    public string $tab = 'all';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $payment = '';

    #[Url]
    public string $fulfillment = '';

    #[Url(as: 'date')]
    public string $period = '';

    #[Url]
    public string $sort = 'newest';

    /** @var list<string> */
    public array $selected = [];

    public function mount(): void
    {
        $this->authorize('orders');
    }

    public function updating(string $name): void
    {
        if (in_array($name, ['tab', 'search', 'payment', 'fulfillment', 'sort'], true)) {
            $this->resetPage();
            $this->selected = [];
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'payment', 'fulfillment', 'period', 'from', 'to');
    }

    private function query(): Builder
    {
        $sort = array_key_exists($this->sort, self::SORTS) ? $this->sort : 'newest';
        $search = Str::limit(trim($this->search), 100, '');

        return Order::query()
            ->with('customer:id,first_name,last_name')
            ->withSum('items as items_quantity', 'quantity')
            ->when($this->tab === 'all', fn ($q) => $q->whereNull('archived_at'))
            ->when($this->tab === 'to_confirm', fn ($q) => $q->open()->whereIn('confirmation_status', [ConfirmationStatus::Pending, ConfirmationStatus::Unreachable]))
            ->when($this->tab === 'unfulfilled', fn ($q) => $q->open()->where('fulfillment_status', FulfillmentStatus::Unfulfilled))
            ->when($this->tab === 'unpaid', fn ($q) => $q->whereNull('cancelled_at')->where('financial_status', FinancialStatus::Pending))
            ->when($this->tab === 'open', fn ($q) => $q->open())
            ->when($this->tab === 'archived', fn ($q) => $q->whereNotNull('archived_at'))
            ->when($search !== '', function ($q) use ($search) {
                $number = ltrim($search, '#');
                $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
                $q->where(function ($q) use ($number, $term) {
                    if (ctype_digit($number)) {
                        $q->orWhere('number', (int) $number);
                    }
                    $q->orWhere('email', 'like', $term)
                        ->orWhere('phone', 'like', $term)
                        ->orWhereHas('customer', fn ($c) => $c->whereRaw("CONCAT(first_name, ' ', last_name) like ?", [$term]));
                });
            })
            ->when(FinancialStatus::tryFrom($this->payment), fn ($q, $s) => $q->where('financial_status', $s))
            ->when(FulfillmentStatus::tryFrom($this->fulfillment), fn ($q, $s) => $q->where('fulfillment_status', $s))
            ->when($this->period === 'today', fn ($q) => $q->where('placed_at', '>=', today()))
            ->when(in_array($this->period, ['7', '30', '90'], true), fn ($q) => $q->where('placed_at', '>=', today()->subDays((int) $this->period - 1)))
            ->when($this->customRange(), fn ($q, $range) => $q->whereBetween('placed_at', [$range[0]->startOfDay(), $range[1]->endOfDay()]))
            ->when($sort === 'newest', fn ($q) => $q->latest('placed_at')->latest('id'))
            ->when($sort === 'oldest', fn ($q) => $q->oldest('placed_at'))
            ->when($sort === 'total_desc', fn ($q) => $q->orderByDesc('total'))
            ->when($sort === 'total', fn ($q) => $q->orderBy('total'));
    }

    public function togglePage(bool $checked): void
    {
        $ids = $this->query()->paginate($this->perPage())->pluck('id')->map(fn ($id) => (string) $id)->all();

        $this->selected = $checked
            ? array_values(array_unique([...$this->selected, ...$ids]))
            : array_values(array_diff($this->selected, $ids));
    }

    /** @return list<int> */
    private function selectedIds(): array
    {
        $this->validate(['selected' => ['required', 'array', 'max:100'], 'selected.*' => ['integer']]);

        return array_map('intval', $this->selected);
    }

    public function markFulfilled(FulfillOrder $fulfill): void
    {
        $this->authorize('orders');
        $count = 0;
        foreach (Order::whereIn('id', $this->selectedIds())->orderBy('id')->get() as $order) {
            $count += (int) $fulfill->handle($order);
        }

        $this->selected = [];
        $this->dispatch('toast', message: $count.' commande(s) marquée(s) comme traitée(s)');
    }

    public function markPaid(MarkOrderPaid $pay): void
    {
        $this->authorize('orders');
        $count = 0;
        foreach (Order::whereIn('id', $this->selectedIds())->orderBy('id')->get() as $order) {
            $count += (int) $pay->handle($order);
        }

        $this->selected = [];
        $this->dispatch('toast', message: $count.' commande(s) marquée(s) comme payée(s)');
    }

    public function markConfirmed(ConfirmOrder $confirm): void
    {
        $this->authorize('orders');
        $count = 0;
        foreach (Order::whereIn('id', $this->selectedIds())->whereNull('cancelled_at')->orderBy('id')->get() as $order) {
            if ($order->confirmation_status !== ConfirmationStatus::Confirmed) {
                $confirm->handle($order, ConfirmationStatus::Confirmed);
                $count++;
            }
        }

        $this->selected = [];
        $this->dispatch('toast', message: $count.' commande(s) confirmée(s)');
    }

    public function archive(bool $archive = true): void
    {
        $this->authorize('orders');
        $ids = $this->selectedIds();

        Order::whereIn('id', $ids)->update(['archived_at' => $archive ? now() : null]);
        ActivityLog::record($archive ? 'order.bulk_archived' : 'order.bulk_unarchived', null, ['ids' => $ids]);

        $this->selected = [];
        $this->dispatch('toast', message: count($ids).' commande(s) '.($archive ? 'archivée(s)' : 'désarchivée(s)'));
    }

    public function print(): void
    {
        $this->authorize('orders');
        $ids = $this->selectedIds();

        $this->dispatch('open-url', url: SignedUrl::temporarySignedRoute('admin.orders.documents', now()->addMinutes(10), ['type' => 'bon-de-livraison', 'ids' => implode(',', $ids)]));
    }

    public function import(): void
    {
        $this->authorize('orders');
        $this->validate(['importFile' => ImportFile::rules()]);

        $path = ImportFile::store($this->importFile);
        ImportOrders::start(auth()->id(), $path);
        ActivityLog::record('order.import_started', null, ['file' => $path]);

        $this->reset('importFile');
        $this->dispatch('close-modal', name: 'import');
        $this->dispatch('background-task-started');
        $this->dispatch('toast', message: 'Import lancé : suivez la progression en haut de la page');
    }

    public function export(string $format = 'xlsx'): void
    {
        $this->authorize('orders');
        ExportOrders::start(auth()->id(), ['ids' => $this->selected ? $this->selectedIds() : []], $format);

        $this->dispatch('background-task-started');
        $this->dispatch('toast', message: 'Export lancé : suivez la progression en haut de la page');
    }

    /** Refresh the list when an import finishes (event sent by the progress panel). */
    #[On('background-task-finished')]
    public function refreshAfterTask(): void {}

    public function render(): View
    {
        $orders = $this->query()->paginate($this->perPage());

        return view('livewire.admin.orders.index', [
            'orders' => $orders,
            'pageIds' => $orders->pluck('id')->map(fn ($id) => (string) $id)->all(),
            'hasAny' => Order::exists(),
            'rangeLabel' => $this->rangeLabel(),
        ]);
    }
}
