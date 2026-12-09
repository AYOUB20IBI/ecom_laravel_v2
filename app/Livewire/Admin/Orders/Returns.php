<?php

namespace App\Livewire\Admin\Orders;

use App\Actions\Orders\ManageReturn;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\ProductVariant;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** « Retours » card of the order page: open a return / exchange, receive, close, cancel, refund. */
class Returns extends Component
{
    #[Locked]
    public int $orderId;

    /** @var array<int|string, string> order_item id => quantity */
    public array $returnQuantities = [];

    /** @var array<int|string, string> order_item id => replacement variant id */
    public array $returnReplacements = [];

    public string $returnType = 'return';

    public string $returnReason = '';

    public string $returnNote = '';

    #[Locked]
    public ?int $receivingId = null;

    public bool $receiveRestock = true;

    public function mount(int $orderId): void
    {
        $this->authorize('orders');
        $this->orderId = $orderId;
    }

    #[Computed]
    public function order(): Order
    {
        return Order::query()->with(['items.product.featuredImage', 'returns.exchangeOrder:id,number'])->findOrFail($this->orderId);
    }

    /** Variants offered as replacement, per product of the order. */
    #[Computed]
    public function replacementOptions(): array
    {
        $productIds = $this->order->items->pluck('product_id')->filter()->unique();
        $variants = ProductVariant::query()->whereIn('product_id', $productIds)->orderBy('position')->get()->groupBy('product_id');

        return $this->order->items->mapWithKeys(fn ($item) => [
            $item->id => ($variants[$item->product_id] ?? new Collection)->mapWithKeys(fn (ProductVariant $v) => [
                $v->id => ($v->title() ?? 'Variante unique').' · '.Money::format($v->price).($v->track_inventory ? ' · '.max(0, $v->stock).' en stock' : ''),
            ])->all(),
        ])->all();
    }

    public function openReturn(): void
    {
        $this->authorize('orders');
        $this->resetValidation();
        $this->returnQuantities = $this->order->items->mapWithKeys(fn ($item) => [$item->id => '0'])->all();
        $this->returnReplacements = $this->order->items->mapWithKeys(fn ($item) => [$item->id => (string) ($item->variant_id ?? '')])->all();
        $this->returnType = 'return';
        $this->returnReason = OrderReturn::REASONS[0];
        $this->returnNote = '';

        $this->dispatch('open-modal', name: 'return-open');
    }

    public function save(ManageReturn $returns): void
    {
        $this->authorize('orders');
        $this->validate([
            'returnType' => ['required', Rule::in(array_keys(OrderReturn::TYPES))],
            'returnReason' => ['nullable', 'string', Rule::in(OrderReturn::REASONS)],
            'returnNote' => ['nullable', 'string', 'max:1000'],
            'returnQuantities' => ['array', 'max:200'],
            'returnQuantities.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'returnReplacements' => ['array', 'max:200'],
            'returnReplacements.*' => ['nullable', 'integer', 'min:1'],
        ]);

        $ids = $this->order->items->pluck('id')->all();
        $quantities = collect($this->returnQuantities)->filter(fn ($q, $id) => in_array((int) $id, $ids, true))->map(fn ($q) => (int) $q)->all();
        // A replacement must be a variant of the same product.
        $options = $this->replacementOptions;
        $replacements = collect($this->returnReplacements)
            ->filter(fn ($variantId, $itemId) => isset($options[(int) $itemId][(int) $variantId]))
            ->map(fn ($v) => (int) $v)->all();

        $return = $returns->open($this->order, $quantities, $this->returnType, $this->returnReason, trim($this->returnNote), $replacements);
        $this->refresh();

        $this->dispatch('close-modal', name: 'return-open');
        $this->dispatch('toast', message: ($return->isExchange() ? 'Échange ' : 'Retour ').$return->name().' créé');
    }

    public function startReceive(int $id): void
    {
        $this->authorize('orders');
        $this->receivingId = $this->find($id)->id;
        $this->receiveRestock = true;
        $this->dispatch('open-modal', name: 'return-receive');
    }

    public function receive(ManageReturn $returns): void
    {
        $this->authorize('orders');
        $this->validate(['receiveRestock' => ['boolean']]);
        $returns->receive($this->find((int) $this->receivingId), $this->receiveRestock);
        $this->receivingId = null;
        $this->refresh();

        $this->dispatch('close-modal', name: 'return-receive');
        $this->dispatch('toast', message: 'Retour marqué comme reçu');
    }

    public function close(int $id, ManageReturn $returns): void
    {
        $this->authorize('orders');
        $return = $returns->close($this->find($id));
        $this->refresh();

        $this->dispatch('toast', message: $return->exchange_order_id ? 'Échange clôturé : commande créée' : 'Retour clôturé');
    }

    public function cancelReturn(int $id, ManageReturn $returns): void
    {
        $this->authorize('orders');
        $returns->cancel($this->find($id));
        $this->refresh();

        $this->dispatch('toast', message: 'Retour annulé');
    }

    /** Opens the order's refund dialog with the returned items. */
    public function refund(int $id): void
    {
        $this->authorize('orders');
        $return = $this->find($id);
        $quantities = collect($return->items)->mapWithKeys(fn ($l) => [(int) $l['order_item_id'] => (int) $l['quantity']])->all();

        $this->dispatch('return-refund', quantities: $quantities, restocked: $return->restocked);
    }

    private function find(int $id): OrderReturn
    {
        // Only returns of this order (filtered in SQL).
        return OrderReturn::query()->where('order_id', $this->orderId)->findOrFail($id);
    }

    private function refresh(): void
    {
        unset($this->order, $this->replacementOptions);
        $this->dispatch('order-updated');
    }

    public function render(): View
    {
        $order = $this->order;

        return view('livewire.admin.orders.returns', [
            'order' => $order,
            'canOpen' => ManageReturn::canOpen($order),
            'returnable' => ManageReturn::returnableQuantities($order),
        ]);
    }
}
