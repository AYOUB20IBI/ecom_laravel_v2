<?php

namespace App\Livewire\Admin\Customers;

use App\Models\ActivityLog;
use App\Models\Customer;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public int $customerId;

    public string $note = '';

    public string $tags = '';

    // Edit contact modal
    public string $firstName = '';

    public string $lastName = '';

    public string $email = '';

    public string $phone = '';

    public bool $acceptsMarketing = false;

    // Address modal
    #[Locked]
    public ?int $addressId = null;

    /** @var array<string, string|bool> */
    public array $address = [];

    public function mount(Customer $customer): void
    {
        $this->authorize('customers');

        $this->customerId = $customer->id;
        $this->fillFrom($customer);
    }

    private function fillFrom(Customer $customer): void
    {
        $this->note = (string) $customer->note;
        $this->tags = implode(', ', $customer->tags ?? []);
        $this->firstName = $customer->first_name;
        $this->lastName = $customer->last_name;
        $this->email = $customer->email;
        $this->phone = (string) $customer->phone;
        $this->acceptsMarketing = $customer->accepts_marketing;
    }

    #[Computed]
    public function customer(): Customer
    {
        return Customer::query()->with('addresses')->findOrFail($this->customerId);
    }

    public function saveNote(): void
    {
        $this->authorize('customers');
        $this->validate(['note' => ['nullable', 'string', 'max:5000'], 'tags' => ['nullable', 'string', 'max:500']]);

        $tags = collect(explode(',', $this->tags))->map(fn ($t) => Str::limit(trim($t), 40, ''))->filter()->unique()->take(30)->values()->all();
        $this->customer->update(['note' => trim($this->note) ?: null, 'tags' => $tags ?: null]);
        $this->tags = implode(', ', $tags);
        unset($this->customer);

        $this->dispatch('toast', message: 'Client enregistré');
    }

    public function saveContact(): void
    {
        $this->authorize('customers');
        $data = $this->validate([
            'firstName' => ['required', 'string', 'max:80'],
            'lastName' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('customers', 'email')->ignore($this->customerId)],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+().\s-]{6,30}$/'],
            'acceptsMarketing' => ['boolean'],
        ]);

        $customer = $this->customer;
        $customer->update([
            'first_name' => trim($data['firstName']),
            'last_name' => trim($data['lastName']),
            'email' => Str::lower(trim($data['email'])),
            'phone' => $data['phone'] ?: null,
            'accepts_marketing' => $data['acceptsMarketing'],
        ]);
        ActivityLog::record('customer.updated', $customer, $customer->getChanges());
        unset($this->customer);

        $this->dispatch('close-modal', name: 'contact');
        $this->dispatch('toast', message: 'Coordonnées enregistrées');
    }

    public function editAddress(?int $id = null): void
    {
        $this->authorize('customers');
        $this->resetValidation();
        $address = $id ? $this->customer->addresses()->findOrFail($id) : null;

        $this->addressId = $address?->id;
        $this->address = [
            'first_name' => $address->first_name ?? $this->customer->first_name,
            'last_name' => $address->last_name ?? $this->customer->last_name,
            'phone' => (string) ($address->phone ?? $this->customer->phone),
            'address1' => (string) $address?->address1,
            'address2' => (string) $address?->address2,
            'city' => (string) $address?->city,
            'zip' => (string) $address?->zip,
            'country' => $address->country ?? 'MA',
            'is_default' => $address ? $address->is_default : $this->customer->addresses->isEmpty(),
        ];

        $this->dispatch('open-modal', name: 'address');
    }

    public function saveAddress(): void
    {
        $this->authorize('customers');
        $data = $this->validate([
            'address.first_name' => ['required', 'string', 'max:80'],
            'address.last_name' => ['required', 'string', 'max:80'],
            'address.phone' => ['nullable', 'string', 'max:30'],
            'address.address1' => ['required', 'string', 'max:190'],
            'address.address2' => ['nullable', 'string', 'max:190'],
            'address.city' => ['required', 'string', 'max:120'],
            'address.zip' => ['nullable', 'string', 'max:20'],
            'address.country' => ['required', 'string', 'size:2', 'alpha'],
            'address.is_default' => ['boolean'],
        ])['address'];

        $data['country'] = strtoupper($data['country']);
        $customer = $this->customer;
        $address = $this->addressId ? $customer->addresses()->findOrFail($this->addressId) : $customer->addresses()->make();
        $address->fill($data)->save();

        if ($address->is_default) {
            $customer->addresses()->whereKeyNot($address->id)->update(['is_default' => false]);
        }
        unset($this->customer);

        $this->dispatch('close-modal', name: 'address');
        $this->dispatch('toast', message: 'Adresse enregistrée');
    }

    public function deleteAddress(int $id): void
    {
        $this->authorize('customers');
        $this->customer->addresses()->findOrFail($id)->delete();
        unset($this->customer);

        $this->dispatch('toast', message: 'Adresse supprimée');
    }

    public function toggleDisabled(): void
    {
        $this->authorize('customers');
        $customer = $this->customer;
        $customer->update(['is_disabled' => ! $customer->is_disabled]);
        ActivityLog::record($customer->is_disabled ? 'customer.disabled' : 'customer.enabled', $customer);
        unset($this->customer);

        $this->dispatch('toast', message: $customer->is_disabled ? 'Compte client désactivé' : 'Compte client réactivé');
    }

    public function render(): View
    {
        $customer = $this->customer;
        $orders = $customer->orders()->withSum('items as items_quantity', 'quantity')->limit(10)->get();
        $counted = $customer->orders()->reorder()->whereNull('cancelled_at');

        return view('livewire.admin.customers.show', [
            'customer' => $customer,
            'orders' => $orders,
            'firstOrderAt' => (clone $counted)->min('placed_at'),
            'lastOrder' => $orders->first(),
            'average' => $customer->orders_count > 0 ? intdiv($customer->total_spent, $customer->orders_count) : 0,
        ])->title($customer->name());
    }
}
