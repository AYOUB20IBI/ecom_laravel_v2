<?php

namespace App\Livewire\Admin\DraftOrders;

use App\Actions\Orders\CompleteDraftOrder;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\DraftOrder;
use App\Models\ProductVariant;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Form extends Component
{
    public const MAX_LINES = 100;

    #[Locked]
    public ?int $draftId = null;

    /** @var list<array{variant_id:int, quantity:int}> variant ids are only added through addVariant() */
    public array $lines = [];

    #[Locked]
    public ?int $customerId = null;

    public string $email = '';

    public string $phone = '';

    /** @var array<string, string> */
    public array $address = [];

    public string $discountCode = '';

    public string $note = '';

    public string $productSearch = '';

    public string $customerSearch = '';

    public bool $markPaid = false;

    public function mount(?DraftOrder $draftOrder = null): void
    {
        $this->authorize('orders');
        $this->address = self::emptyAddress();

        if ($draftOrder?->exists) {
            $this->draftId = $draftOrder->id;
            $this->lines = collect($draftOrder->items)->map(fn ($i) => ['variant_id' => (int) $i['variant_id'], 'quantity' => (int) $i['quantity']])->values()->all();
            $this->customerId = $draftOrder->customer_id;
            $this->email = (string) $draftOrder->email;
            $this->phone = (string) $draftOrder->phone;
            $this->address = array_replace(self::emptyAddress(), array_map('strval', $draftOrder->shipping_address ?? []));
            $this->discountCode = (string) $draftOrder->discount_code;
            $this->note = (string) $draftOrder->note;
        }
    }

    private static function emptyAddress(): array
    {
        return ['first_name' => '', 'last_name' => '', 'phone' => '', 'address1' => '', 'address2' => '', 'city' => '', 'zip' => '', 'country' => 'MA'];
    }

    #[Computed]
    public function draft(): ?DraftOrder
    {
        return $this->draftId ? DraftOrder::query()->with('order:id,number')->findOrFail($this->draftId) : null;
    }

    #[Computed]
    public function customer(): ?Customer
    {
        return $this->customerId ? Customer::query()->with('defaultAddress')->find($this->customerId) : null;
    }

    // ── Produits ────────────────────────────────────────────────

    public function addVariant(int $variantId): void
    {
        $this->authorize('orders');
        $this->ensureOpen();

        $variant = ProductVariant::query()->whereHas('product')->findOrFail($variantId);

        foreach ($this->lines as $i => $line) {
            if ($line['variant_id'] === $variant->id) {
                $this->lines[$i]['quantity'] = min(9999, $line['quantity'] + 1);
                $this->productSearch = '';

                return;
            }
        }

        if (count($this->lines) >= self::MAX_LINES) {
            $this->addError('lines', 'Un brouillon peut contenir au plus '.self::MAX_LINES.' produits.');

            return;
        }

        $this->lines[] = ['variant_id' => $variant->id, 'quantity' => 1];
        $this->productSearch = '';
    }

    public function removeLine(int $index): void
    {
        $this->authorize('orders');
        $this->ensureOpen();
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
    }

    // ── Client ──────────────────────────────────────────────────

    public function selectCustomer(int $id): void
    {
        $this->authorize('orders');
        $this->ensureOpen();

        $customer = Customer::query()->with('defaultAddress')->findOrFail($id);
        $this->customerId = $customer->id;
        $this->email = $customer->email;
        $this->phone = (string) $customer->phone;
        $this->customerSearch = '';
        unset($this->customer);

        if ($default = $customer->defaultAddress) {
            $this->address = array_replace(self::emptyAddress(), array_map('strval', $default->toSnapshot()));
        } elseif ($this->address['first_name'] === '' && $this->address['last_name'] === '') {
            $this->address['first_name'] = $customer->first_name;
            $this->address['last_name'] = $customer->last_name;
        }
    }

    public function removeCustomer(): void
    {
        $this->authorize('orders');
        $this->ensureOpen();
        $this->customerId = null;
        unset($this->customer);
    }

    // ── Enregistrer / créer la commande ─────────────────────────

    protected function rules(): array
    {
        return [
            'lines' => ['array', 'max:'.self::MAX_LINES],
            'lines.*.variant_id' => ['required', 'integer', 'distinct', 'exists:product_variants,id'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:9999'],
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+().\s-]{6,30}$/'],
            'address.first_name' => ['nullable', 'string', 'max:80'],
            'address.last_name' => ['nullable', 'string', 'max:80'],
            'address.phone' => ['nullable', 'string', 'max:30'],
            'address.address1' => ['nullable', 'string', 'max:190'],
            'address.address2' => ['nullable', 'string', 'max:190'],
            'address.city' => ['nullable', 'string', 'max:120'],
            'address.zip' => ['nullable', 'string', 'max:20'],
            'address.country' => ['required', 'string', 'size:2', 'alpha'],
            'discountCode' => ['nullable', 'string', 'max:40'],
            'note' => ['nullable', 'string', 'max:5000'],
        ];
    }

    protected function validationAttributes(): array
    {
        return ['lines.*.quantity' => 'quantité', 'address.address1' => 'adresse', 'address.city' => 'ville', 'address.country' => 'pays'];
    }

    public function save(): void
    {
        $this->authorize('orders');
        $this->ensureOpen();
        $draft = $this->persist();

        $this->dispatch('toast', message: 'Brouillon enregistré');

        if (! $this->draftId) {
            $this->redirectRoute('admin.draft-orders.edit', $draft, navigate: true);
        }
    }

    public function complete(CompleteDraftOrder $complete): void
    {
        $this->authorize('orders');
        $this->ensureOpen();

        $draft = $this->persist();
        $order = $complete->handle($draft, $this->markPaid);

        session()->flash('toast', 'Commande '.$order->name().' créée');
        $this->redirectRoute('admin.orders.show', $order, navigate: true);
    }

    public function delete(): void
    {
        $this->authorize('orders');
        $this->ensureOpen();

        if ($draft = $this->draft) {
            ActivityLog::record('draft_order.deleted', $draft, ['items' => $draft->items]);
            $draft->delete();
        }

        $this->redirectRoute('admin.draft-orders.index', navigate: true);
    }

    private function persist(): DraftOrder
    {
        $this->validate();

        $code = Str::upper(trim($this->discountCode));
        $address = array_map(fn ($v) => trim((string) $v), $this->address);
        $address['country'] = Str::upper($address['country']);

        $data = [
            'customer_id' => $this->customerId,
            'email' => Str::lower(trim($this->email)) ?: null,
            'phone' => trim($this->phone) ?: null,
            'items' => collect($this->lines)->map(fn ($l) => ['variant_id' => (int) $l['variant_id'], 'quantity' => (int) $l['quantity']])->values()->all(),
            'discount_code' => $code ?: null,
            'shipping_address' => array_filter($address, fn ($v) => $v !== '') ? $address : null,
            'note' => trim($this->note) ?: null,
        ];

        $draft = $this->draft ?? new DraftOrder(['user_id' => auth()->id()]);
        $draft->fill($data)->save();
        $this->discountCode = $code;

        return $draft;
    }

    private function ensureOpen(): void
    {
        abort_if($this->draft && ! $this->draft->isOpen(), 403);
    }

    // ── Rendu ───────────────────────────────────────────────────

    /** Discount to apply (null + message when the code can't be used). */
    private function discountFor(int $subtotal, array $priced = []): array
    {
        $code = Str::upper(trim($this->discountCode));
        if ($code === '') {
            return [null, null];
        }

        $discount = Discount::query()->where('code', $code)->first();
        $reason = $discount && ! $discount->isAutomatic() ? $discount->rejectionFor($subtotal, Str::lower(trim($this->email)) ?: null, $priced) : 'Ce code promo n\'est pas valide.';
        if (! $reason && $discount->usage_limit && $discount->used_count >= $discount->usage_limit) {
            $reason = 'Ce code promo a atteint sa limite d\'utilisation.';
        }

        return $reason ? [null, $reason] : [$discount, null];
    }

    public function render(): View
    {
        $preview = new DraftOrder([
            'items' => $this->lines,
            'shipping_address' => $this->address,
        ]);
        /** @var Collection $lines */
        $lines = $preview->lines();
        $subtotal = $lines->filter(fn ($l) => $l['variant'])->sum(fn ($l) => $l['variant']->price * $l['quantity']);
        $priced = $lines->filter(fn ($l) => $l['variant'])->map(fn ($l) => ['product_id' => $l['variant']->product_id, 'price' => $l['variant']->price, 'quantity' => $l['quantity']])->values()->all();
        [$discount, $discountError] = $this->discountFor($subtotal, $priced);
        $totals = $preview->totals($lines, $discount);

        $term = trim(Str::limit($this->productSearch, 100, ''));
        $results = $term === '' ? collect() : ProductVariant::query()
            ->with(['product:id,title', 'product.images' => fn ($q) => $q->limit(1), 'image'])
            ->whereHas('product')
            ->where(fn (Builder $q) => $q
                ->whereHas('product', fn (Builder $p) => $p->where('title', 'like', '%'.$term.'%'))
                ->orWhere('sku', 'like', '%'.$term.'%')
                ->orWhere('barcode', $term))
            ->orderBy('product_id')->orderBy('position')
            ->limit(20)->get();

        $customerTerm = trim(Str::limit($this->customerSearch, 100, ''));
        $customers = $customerTerm === '' || $this->customerId ? collect() : Customer::query()
            ->where(fn (Builder $q) => $q->where('first_name', 'like', '%'.$customerTerm.'%')
                ->orWhere('last_name', 'like', '%'.$customerTerm.'%')
                ->orWhere('email', 'like', '%'.$customerTerm.'%')
                ->orWhere('phone', 'like', '%'.$customerTerm.'%'))
            ->orderBy('first_name')->limit(8)->get(['id', 'first_name', 'last_name', 'email']);

        $draft = $this->draft;

        return view('livewire.admin.draft-orders.form', [
            'draft' => $draft,
            'locked' => $draft && ! $draft->isOpen(),
            'rows' => $lines,
            'totals' => $totals,
            'discountError' => $discountError,
            'results' => $results,
            'customers' => $customers,
        ])->title($draft ? 'Brouillon '.$draft->name() : 'Créer une commande');
    }
}
