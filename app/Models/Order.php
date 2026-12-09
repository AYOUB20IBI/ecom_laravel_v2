<?php

namespace App\Models;

use App\Casts\Cents;
use App\Enums\ConfirmationStatus;
use App\Enums\FinancialStatus;
use App\Enums\FulfillmentStatus;
use App\Models\Concerns\HasMetafields;
use App\Payments\Gateways;
use App\Support\AdminNotifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Money columns are integer cents (Cents cast).
 *
 * @property int $subtotal
 * @property int $discount_total
 * @property int $shipping_total
 * @property int $tax_total
 * @property int $total
 * @property int $refunded_total
 */
class Order extends Model
{
    use HasFactory, HasMetafields;

    protected $fillable = [
        'customer_id', 'email', 'phone', 'financial_status', 'fulfillment_status', 'subtotal', 'discount_code',
        'discount_total', 'shipping_title', 'shipping_total', 'tax_total', 'total', 'refunded_total', 'shipping_address',
        'billing_address', 'customer_note', 'tags', 'tracking_number', 'tracking_url', 'cancelled_at', 'cancel_reason',
        'archived_at', 'placed_at', 'payment_method', 'payment_reference', 'confirmation_status', 'confirmation_attempts', 'last_contact_at', 'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'financial_status' => FinancialStatus::class,
            'fulfillment_status' => FulfillmentStatus::class,
            'confirmation_status' => ConfirmationStatus::class,
            'last_contact_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'subtotal' => Cents::class,
            'discount_total' => Cents::class,
            'shipping_total' => Cents::class,
            'tax_total' => Cents::class,
            'total' => Cents::class,
            'refunded_total' => Cents::class,
            'shipping_address' => 'array',
            'billing_address' => 'array',
            'tags' => 'array',
            'cancelled_at' => 'datetime',
            'archived_at' => 'datetime',
            'placed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            $order->placed_at ??= now();
            $order->financial_status ??= FinancialStatus::Pending;
            $order->fulfillment_status ??= FulfillmentStatus::Unfulfilled;
            // New orders wait for the team's call (cash on delivery); pass null explicitly to skip it.
            if (! array_key_exists('confirmation_status', $order->getAttributes())) {
                $order->confirmation_status = ConfirmationStatus::Pending;
            }
        });

        // #1001, #1002… (id + 1000)
        static::created(function (Order $order) {
            $order->number = $order->id + 1000;
            $order->saveQuietly();

            AdminNotifier::newOrder($order);
        });
    }

    public function name(): string
    {
        return '#'.$this->number;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->latest('id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class)->latest('id');
    }

    public function paymentTransactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class)->latest('id');
    }

    /** Label of the way the order was paid (« Stripe », « Paiement à la livraison »…). */
    public function paymentMethodLabel(): string
    {
        return Gateways::label($this->payment_method ?: 'cod');
    }

    public function returns(): HasMany
    {
        return $this->hasMany(OrderReturn::class)->latest('id');
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function refundableCents(): int
    {
        return max(0, $this->total - $this->refunded_total);
    }

    /** Phone to call: the order's, else the shipping address's. */
    public function contactPhone(): ?string
    {
        return $this->phone ?: (($this->shipping_address['phone'] ?? null) ?: null);
    }

    public function customerName(): string
    {
        $address = $this->shipping_address ?? [];

        return trim(($address['first_name'] ?? '').' '.($address['last_name'] ?? '')) ?: $this->email;
    }

    public function addEvent(string $type, string $message): OrderEvent
    {
        return $this->events()->create(['type' => $type, 'message' => $message, 'user_id' => auth()->id()]);
    }

    /** Orders that count as sales (not cancelled). */
    public function scopeCounted(Builder $query): void
    {
        $query->whereNull('cancelled_at');
    }

    /** Open = not archived, not cancelled. */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('archived_at')->whereNull('cancelled_at');
    }
}
