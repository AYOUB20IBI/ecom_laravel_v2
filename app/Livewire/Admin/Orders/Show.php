<?php

namespace App\Livewire\Admin\Orders;

use App\Actions\Orders\CancelOrder;
use App\Actions\Orders\ConfirmOrder;
use App\Actions\Orders\FulfillOrder;
use App\Actions\Orders\MarkOrderPaid;
use App\Actions\Orders\RefundOrder;
use App\Enums\ConfirmationStatus;
use App\Enums\FinancialStatus;
use App\Http\Controllers\Site\PaymentController;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\PaymentProvider;
use App\Models\Setting;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public int $orderId;

    // Fulfil
    public string $trackingNumber = '';

    public string $trackingUrl = '';

    public bool $notifyCustomer = true;

    // Refund
    /** @var array<int|string, string> */
    public array $refundQuantities = [];

    public string $refundAmount = '0.00';

    public bool $refundRestock = true;

    public string $refundReason = '';

    public const CANCEL_REASONS = ['Demande du client', 'Commande frauduleuse', 'Rupture de stock', 'Paiement refusé', 'Autre'];

    // Cancel
    public string $cancelReason = 'Demande du client';

    public bool $cancelRestock = true;

    // Confirmation (paiement à la livraison)
    public string $confirmationNote = '';

    // Timeline / tags
    public string $comment = '';

    public string $tags = '';

    public function mount(Order $order): void
    {
        $this->authorize('orders');

        $this->orderId = $order->id;
        $this->tags = implode(', ', $order->tags ?? []);
    }

    #[Computed]
    public function order(): Order
    {
        return Order::query()
            ->with(['items.product.featuredImage', 'items.variant:id,stock,track_inventory', 'customer', 'events.user:id,name', 'refunds', 'paymentTransactions'])
            ->findOrFail($this->orderId);
    }

    public function markPaid(MarkOrderPaid $pay): void
    {
        $this->authorize('orders');
        $pay->handle($this->order);
        unset($this->order);

        $this->dispatch('toast', message: 'Commande marquée comme payée');
    }

    public function fulfill(FulfillOrder $fulfill): void
    {
        $this->authorize('orders');
        $this->validate([
            'trackingNumber' => ['nullable', 'string', 'max:120'],
            'trackingUrl' => ['nullable', 'url:http,https', 'max:500'],
            'notifyCustomer' => ['boolean'],
        ]);

        $fulfill->handle($this->order, trim($this->trackingNumber), trim($this->trackingUrl), $this->notifyCustomer);
        unset($this->order);

        $this->dispatch('close-modal', name: 'fulfill');
        $this->dispatch('toast', message: 'Articles traités');
    }

    public function openRefund(): void
    {
        $this->authorize('orders');
        $this->resetValidation();
        $this->refundQuantities = $this->order->items->mapWithKeys(fn ($item) => [$item->id => '0'])->all();
        $this->refundAmount = '0.00';
        $this->refundReason = '';
        $this->refundRestock = true;

        $this->dispatch('open-modal', name: 'refund');
    }

    /** « Rembourser » on a return: the refund dialog with the returned items. */
    #[On('return-refund')]
    public function refundFromReturn(array $quantities, bool $restocked = false): void
    {
        $this->openRefund();
        $ids = $this->order->items->pluck('id')->all();
        foreach ($quantities as $id => $qty) {
            if (in_array((int) $id, $ids, true)) {
                $this->refundQuantities[(int) $id] = (string) max(0, (int) $qty);
            }
        }
        $this->refundRestock = ! $restocked; // already restocked when received
        $this->updatedRefundQuantities();
    }

    #[On('order-updated')]
    public function refreshOrder(): void
    {
        unset($this->order);
    }

    public function updatedRefundQuantities(): void
    {
        $this->refundAmount = Money::toDecimal(RefundOrder::suggestedAmount($this->order, $this->cleanQuantities()));
    }

    /** @return array<int, int> */
    private function cleanQuantities(): array
    {
        $ids = $this->order->items->pluck('id')->all();

        return collect($this->refundQuantities)
            ->filter(fn ($qty, $id) => in_array((int) $id, $ids, true))
            ->map(fn ($qty) => max(0, (int) $qty))
            ->all();
    }

    public function refund(RefundOrder $refund): void
    {
        $this->authorize('orders');
        $this->validate([
            'refundQuantities' => ['array', 'max:200'],
            'refundQuantities.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'refundAmount' => Money::rule(),
            'refundRestock' => ['boolean'],
            'refundReason' => ['nullable', 'string', 'max:255'],
        ]);

        $refund->handle($this->order, $this->cleanQuantities(), Money::toCents($this->refundAmount), $this->refundRestock, trim($this->refundReason));
        unset($this->order);

        $this->dispatch('close-modal', name: 'refund');
        $this->dispatch('toast', message: 'Remboursement enregistré');
    }

    public function cancel(CancelOrder $cancel): void
    {
        $this->authorize('orders');
        $this->validate(['cancelReason' => ['required', 'string', Rule::in(self::CANCEL_REASONS)], 'cancelRestock' => ['boolean']]);

        $cancel->handle($this->order, $this->cancelReason, $this->cancelRestock);
        unset($this->order);

        $this->dispatch('close-modal', name: 'cancel');
        $this->dispatch('toast', message: 'Commande annulée');
    }

    public function confirm(string $status, ConfirmOrder $confirm): void
    {
        $this->authorize('orders');
        $this->validate(['confirmationNote' => ['nullable', 'string', 'max:500']]);
        $status = ConfirmationStatus::tryFrom($status) ?? abort(422);

        $confirm->handle($this->order, $status, $this->confirmationNote);
        $this->reset('confirmationNote');
        unset($this->order);

        $this->dispatch('toast', message: match ($status) {
            ConfirmationStatus::Confirmed => 'Commande confirmée',
            ConfirmationStatus::Unreachable => 'Tentative enregistrée : client injoignable',
            ConfirmationStatus::Declined => 'Commande annulée par le client',
            ConfirmationStatus::Pending => 'Remise à confirmer',
        });
    }

    /** wa.me link with a ready-made French message. */
    public function whatsappUrl(): ?string
    {
        $order = $this->order;
        $number = ConfirmOrder::whatsappNumber($order->contactPhone());
        if (! $number) {
            return null;
        }
        $store = (string) (Setting::get('store.name') ?: config('app.name'));
        $text = 'Bonjour '.($order->shipping_address['first_name'] ?? '').', merci pour votre commande '.$order->name().' chez '.$store
            .' ('.Money::format($order->total).', paiement à la livraison). Pouvez-vous nous confirmer la livraison à '
            .($order->shipping_address['city'] ?? 'votre adresse').' ? Répondez OUI pour confirmer. Merci !';

        return 'https://wa.me/'.$number.'?text='.rawurlencode($text);
    }

    public function toggleArchive(): void
    {
        $this->authorize('orders');
        $order = $this->order;
        $archive = ! $order->isArchived();

        $order->update(['archived_at' => $archive ? now() : null]);
        $order->addEvent($archive ? 'archived' : 'unarchived', $archive ? 'Commande archivée.' : 'Commande désarchivée.');
        ActivityLog::record($archive ? 'order.archived' : 'order.unarchived', $order);
        unset($this->order);

        $this->dispatch('toast', message: $archive ? 'Commande archivée' : 'Commande désarchivée');
    }

    public function addComment(): void
    {
        $this->authorize('orders');
        $this->validate(['comment' => ['required', 'string', 'max:2000']]);

        $this->order->addEvent('comment', trim($this->comment));
        $this->reset('comment');
        unset($this->order);
    }

    public function saveTags(): void
    {
        $this->authorize('orders');
        $this->validate(['tags' => ['nullable', 'string', 'max:500']]);

        $tags = collect(explode(',', $this->tags))->map(fn ($t) => Str::limit(trim($t), 40, ''))->filter()->unique()->take(30)->values()->all();
        $this->order->update(['tags' => $tags ?: null]);
        $this->tags = implode(', ', $tags);
        unset($this->order);

        $this->dispatch('toast', message: 'Tags enregistrés');
    }

    public function documentUrl(string $type): string
    {
        return URL::temporarySignedRoute('admin.orders.documents', now()->addMinutes(30), ['type' => $type, 'ids' => (string) $this->orderId]);
    }

    public function render(): View
    {
        $order = $this->order;

        return view('livewire.admin.orders.show', [
            'order' => $order,
            'canRefund' => ! in_array($order->financial_status, [FinancialStatus::Pending, FinancialStatus::Refunded], true),
            // Link « Payer en ligne » to send to the customer while the order waits for its payment.
            'paymentLink' => $order->financial_status === FinancialStatus::Pending && ! $order->isCancelled() && $order->total > 0
                && PaymentProvider::query()->activeOnline()->exists()
                ? PaymentController::link($order) : null,
        ])->title('Commande '.$order->name());
    }
}
