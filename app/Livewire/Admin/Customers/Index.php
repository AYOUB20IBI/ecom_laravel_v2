<?php

namespace App\Livewire\Admin\Customers;

use App\Jobs\ExportCustomers;
use App\Jobs\ImportCustomers;
use App\Livewire\Concerns\WithPerPage;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Support\Spreadsheet\ImportFile;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Title('Clients')]
class Index extends Component
{
    use WithFileUploads, WithPagination, WithPerPage;

    public $importFile = null;

    public const MARKETING = ['' => 'Marketing : tous', 'yes' => 'Abonnés', 'no' => 'Non abonnés'];

    public const ORDERS = ['' => 'Commandes : toutes', 'with' => 'Avec commandes', 'without' => 'Sans commande', 'repeat' => 'Clients fidèles (2+)'];

    public const SORTS = ['newest' => 'Plus récents', 'oldest' => 'Plus anciens', 'spent' => 'Montant dépensé', 'orders' => 'Nombre de commandes', 'name' => 'Nom A–Z'];

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $marketing = '';

    #[Url]
    public string $orders = '';

    #[Url]
    public string $sort = 'newest';

    // Create modal
    public string $firstName = '';

    public string $lastName = '';

    public string $email = '';

    public string $phone = '';

    public bool $acceptsMarketing = false;

    public function mount(): void
    {
        $this->authorize('customers');
    }

    public function updating(string $name): void
    {
        if (in_array($name, ['search', 'marketing', 'orders', 'sort'], true)) {
            $this->resetPage();
        }
    }

    public function create(): void
    {
        $this->authorize('customers');

        $data = $this->validate([
            'firstName' => ['required', 'string', 'max:80'],
            'lastName' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email:rfc', 'max:190', 'unique:customers,email'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+().\s-]{6,30}$/'],
            'acceptsMarketing' => ['boolean'],
        ]);

        $customer = Customer::create([
            'first_name' => trim($data['firstName']),
            'last_name' => trim($data['lastName']),
            'email' => Str::lower(trim($data['email'])),
            'phone' => $data['phone'] ?: null,
            'accepts_marketing' => $data['acceptsMarketing'],
        ]);
        ActivityLog::record('customer.created', $customer);

        session()->flash('toast', 'Client créé');
        $this->redirectRoute('admin.customers.show', $customer, navigate: true);
    }

    public function import(): void
    {
        $this->authorize('customers');
        $this->validate(['importFile' => ImportFile::rules()]);

        $path = ImportFile::store($this->importFile);
        ImportCustomers::start(auth()->id(), $path);
        ActivityLog::record('customer.import_started', null, ['file' => $path]);

        $this->reset('importFile');
        $this->dispatch('close-modal', name: 'import');
        $this->dispatch('background-task-started');
        $this->dispatch('toast', message: 'Import lancé : suivez la progression en haut de la page');
    }

    public function export(string $format = 'xlsx'): void
    {
        $this->authorize('customers');
        ExportCustomers::start(auth()->id(), [], $format);

        $this->dispatch('background-task-started');
        $this->dispatch('toast', message: 'Export lancé : suivez la progression en haut de la page');
    }

    /** Refresh the list when an import finishes (event sent by the progress panel). */
    #[On('background-task-finished')]
    public function refreshAfterTask(): void {}

    public function render(): View
    {
        $sort = array_key_exists($this->sort, self::SORTS) ? $this->sort : 'newest';
        $search = Str::limit(trim($this->search), 100, '');
        $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';

        $customers = Customer::query()
            ->with('defaultAddress:id,customer_id,city,country')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereRaw("CONCAT(first_name, ' ', last_name) like ?", [$term])
                ->orWhere('email', 'like', $term)
                ->orWhere('phone', 'like', $term)))
            ->when($this->marketing === 'yes', fn ($q) => $q->where('accepts_marketing', true))
            ->when($this->marketing === 'no', fn ($q) => $q->where('accepts_marketing', false))
            ->when($this->orders === 'with', fn ($q) => $q->where('orders_count', '>', 0))
            ->when($this->orders === 'without', fn ($q) => $q->where('orders_count', 0))
            ->when($this->orders === 'repeat', fn ($q) => $q->where('orders_count', '>=', 2))
            ->when($sort === 'newest', fn ($q) => $q->latest('id'))
            ->when($sort === 'oldest', fn ($q) => $q->oldest('id'))
            ->when($sort === 'spent', fn ($q) => $q->orderByDesc('total_spent'))
            ->when($sort === 'orders', fn ($q) => $q->orderByDesc('orders_count'))
            ->when($sort === 'name', fn ($q) => $q->orderBy('last_name')->orderBy('first_name'))
            ->paginate($this->perPage());

        return view('livewire.admin.customers.index', [
            'customers' => $customers,
            'hasAny' => Customer::exists(),
            'total' => Customer::count(),
        ]);
    }
}
