<?php

namespace App\Livewire\Admin\Orders;

use App\Actions\Orders\EditOrder;
use App\Models\Order;
use App\Models\ProductVariant;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Commandes › Modifier: quantities, removed / added items, shipping address (b7al Shopify). */
class Edit extends Component
{
    #[Locked]
    public int $orderId;

    /** @var array<int|string, string> order_item id => quantity */
    public array $quantities = [];

    /** @var list<array{variant_id: int, quantity: int|string}> variant ids only come from addVariant() */
    public array $added = [];

    /** @var array<string, string> */
    public array $address = [];

    public bool $recalculateShipping = false;

    public string $reason = '';

    public string $productSearch = '';

    public function mount(Order $order): void
    {
        $this->authorize('orders');
        abort_unless(EditOrder::editable($order), 403, 'Cette commande ne peut plus être modifiée.');

        $this->orderId = $order->id;
        $this->quantities = $order->items->mapWithKeys(fn ($item) => [$item->id => (string) $item->quantity])->all();
        $this->address = array_replace(
            ['first_name' => '', 'last_name' => '', 'phone' => '', 'address1' => '', 'address2' => '', 'city' => '', 'zip' => '', 'country' => 'MA'],
            array_map('strval', $order->shipping_address ?? []),
        );
    }

    #[Computed]
    public function order(): Order
    {
        return Order::query()->with(['items.product.featuredImage'])->findOrFail($this->orderId);
    }

    public function addVariant(int $variantId): void
    {
        $this->authorize('orders');
        $variant = ProductVariant::query()->whereHas('product')->findOrFail($variantId);

        foreach ($this->added as $i => $line) {
            if ((int) $line['variant_id'] === $variant->id) {
                $this->added[$i]['quantity'] = min(9999, (int) $line['quantity'] + 1);
                $this->productSearch = '';

                return;
            }
        }
        if (count($this->added) >= 50) {
            return;
        }
        $this->added[] = ['variant_id' => $variant->id, 'quantity' => 1];
        $this->productSearch = '';
    }

    public function removeAdded(int $index): void
    {
        $this->authorize('orders');
        unset($this->added[$index]);
        $this->added = array_values($this->added);
    }

    protected function rules(): array
    {
        return [
            'quantities' => ['array', 'max:'.EditOrder::MAX_LINES],
            'quantities.*' => ['required', 'integer', 'min:0', 'max:9999'],
            'added' => ['array', 'max:50'],
            'added.*.variant_id' => ['required', 'integer', 'distinct'],
            'added.*.quantity' => ['required', 'integer', 'min:1', 'max:9999'],
            'address.first_name' => ['nullable', 'string', 'max:80'],
            'address.last_name' => ['nullable', 'string', 'max:80'],
            'address.phone' => ['nullable', 'string', 'max:30'],
            'address.address1' => ['required', 'string', 'max:190'],
            'address.address2' => ['nullable', 'string', 'max:190'],
            'address.city' => ['required', 'string', 'max:120'],
            'address.zip' => ['nullable', 'string', 'max:20'],
            'address.country' => ['required', 'string', 'size:2', 'alpha'],
            'recalculateShipping' => ['boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function validationAttributes(): array
    {
        return ['quantities.*' => 'quantité', 'added.*.quantity' => 'quantité', 'address.address1' => 'adresse', 'address.city' => 'ville', 'address.country' => 'pays'];
    }

    /** @return array{0: array<int, int>, 1: array<int, int>, 2: array<string, string>} */
    private function input(): array
    {
        $ids = $this->order->items->pluck('id')->all();
        $quantities = collect($this->quantities)
            ->filter(fn ($q, $id) => in_array((int) $id, $ids, true) && is_numeric($q))
            ->mapWithKeys(fn ($q, $id) => [(int) $id => max(0, min(9999, (int) $q))])->all();
        $added = [];
        foreach ($this->added as $line) {
            $added[(int) $line['variant_id']] = max(1, min(9999, (int) $line['quantity']));
        }
        $address = array_map(fn ($v) => Str::limit(trim((string) $v), 190, ''), $this->address);
        $address['country'] = Str::upper($address['country'] ?? 'MA');

        return [$quantities, $added, $address];
    }

    public function save(EditOrder $edit): void
    {
        $this->authorize('orders');
        $this->validate();
        [$quantities, $added, $address] = $this->input();

        $order = $edit->handle($this->order, $quantities, $added, $address, $this->recalculateShipping, $this->reason);

        session()->flash('toast', 'Commande '.$order->name().' modifiée');
        $this->redirectRoute('admin.orders.show', $order, navigate: true);
    }

    public function render(EditOrder $edit): View
    {
        $order = $this->order;
        [$quantities, $added, $address] = $this->input();
        $preview = $edit->preview($order, $quantities, $added, $address, $this->recalculateShipping);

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

        return view('livewire.admin.orders.edit', [
            'order' => $order,
            'preview' => $preview,
            'results' => $results,
            'newLines' => collect($preview['lines'])->filter(fn ($l) => $l['item'] === null)->keyBy(fn ($l) => $l['variant']->id),
        ])->title('Modifier la commande '.$order->name());
    }
}
