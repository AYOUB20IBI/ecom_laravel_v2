<?php

namespace App\Models;

use App\Casts\Cents;
use App\Enums\DiscountType;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * value: for percentage = basis points ×100 stored as decimal (20.00 = 20 %), for fixed = amount.
 * Both are read as cents through the Cents cast: 20 % → 2000, 50 MAD → 5000.
 * Buy X get Y: value = % off the Y items (100.00 = offert).
 *
 * method: code (the customer types it) | automatic (applied without a code, best one wins).
 * applies_to: all | collections | products (target_ids) — the items the discount is computed on
 * (for Buy X get Y: the items to buy; get_applies_to = the items offered, « same » = the same items).
 *
 * @property int $value
 * @property int|null $minimum_subtotal
 */
class Discount extends Model
{
    use HasFactory;

    public const METHODS = ['code' => 'Code de réduction', 'automatic' => 'Remise automatique'];

    public const APPLIES_TO = ['all' => 'Tous les produits', 'collections' => 'Collections spécifiques', 'products' => 'Produits spécifiques'];

    protected $attributes = ['is_active' => true, 'used_count' => 0, 'once_per_customer' => false, 'method' => 'code', 'applies_to' => 'all'];

    protected $fillable = [
        'method', 'code', 'title', 'type', 'value', 'applies_to', 'target_ids', 'minimum_subtotal', 'minimum_quantity',
        'buy_quantity', 'get_quantity', 'get_applies_to', 'get_target_ids', 'max_uses_per_order',
        'usage_limit', 'once_per_customer', 'starts_at', 'ends_at', 'is_active',
    ];

    /** @var array<string, list<int>|null> product ids per target, memoized */
    private array $productIdsCache = [];

    protected function casts(): array
    {
        return [
            'type' => DiscountType::class,
            'value' => Cents::class,
            'minimum_subtotal' => Cents::class,
            'minimum_quantity' => 'integer',
            'buy_quantity' => 'integer',
            'get_quantity' => 'integer',
            'max_uses_per_order' => 'integer',
            'target_ids' => 'array',
            'get_target_ids' => 'array',
            'usage_limit' => 'integer',
            'used_count' => 'integer',
            'once_per_customer' => 'boolean',
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    protected function setCodeAttribute(?string $value): void
    {
        $value = $value !== null ? mb_strtoupper(trim($value)) : null;
        $this->attributes['code'] = $value === '' ? null : $value;
    }

    public function isAutomatic(): bool
    {
        return $this->method === 'automatic';
    }

    /** Code, or title for an automatic discount (what the customer and the order show). */
    public function name(): string
    {
        return (string) ($this->isAutomatic() ? ($this->title ?: 'Remise automatique') : $this->code);
    }

    public function scopeAutomatic(Builder $query): void
    {
        $query->where('method', 'automatic')->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->where(fn ($q) => $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'));
    }

    /** active | scheduled | expired | disabled */
    public function status(): string
    {
        return match (true) {
            ! $this->is_active => 'disabled',
            $this->ends_at && $this->ends_at->isPast() => 'expired',
            $this->usage_limit !== null && $this->used_count >= $this->usage_limit => 'expired',
            $this->starts_at && $this->starts_at->isFuture() => 'scheduled',
            default => 'active',
        };
    }

    public function statusLabel(): string
    {
        return ['active' => 'Active', 'scheduled' => 'Programmée', 'expired' => 'Expirée', 'disabled' => 'Désactivée'][$this->status()];
    }

    public function statusTone(): string
    {
        return ['active' => 'success', 'scheduled' => 'info', 'expired' => 'neutral', 'disabled' => 'neutral'][$this->status()];
    }

    private function percentLabel(): string
    {
        return rtrim(rtrim(Money::toDecimal($this->value), '0'), '.').' %';
    }

    /** "20 % de réduction", "50,00 MAD de réduction", "Livraison gratuite", "Achetez 2, obtenez 1 offert" */
    public function summary(): string
    {
        $on = match ($this->applies_to) {
            'collections' => ' sur '.count($this->target_ids ?? []).' collection(s)',
            'products' => ' sur '.count($this->target_ids ?? []).' produit(s)',
            default => '',
        };
        $text = match ($this->type) {
            DiscountType::Percentage => $this->percentLabel().' de réduction'.$on,
            DiscountType::Fixed => Money::format($this->value).' de réduction'.$on,
            DiscountType::FreeShipping => 'Livraison gratuite',
            DiscountType::BuyXGetY => 'Achetez '.$this->buy_quantity.', obtenez '.$this->get_quantity.' '
                .($this->value >= 10000 ? 'offert(s)' : 'à −'.$this->percentLabel()),
        };
        if ($this->minimum_subtotal) {
            $text .= ' · minimum '.Money::format($this->minimum_subtotal);
        }
        if ($this->minimum_quantity) {
            $text .= ' · minimum '.$this->minimum_quantity.' article(s)';
        }

        return $text;
    }

    /**
     * Discount amount for a subtotal (cents), when the items are unknown (orders already placed).
     * Free shipping returns 0 here: the shipping line is zeroed by CalculateTotals.
     */
    public function amountFor(int $subtotal): int
    {
        return match ($this->type) {
            DiscountType::Percentage => min($subtotal, Money::percent($subtotal, $this->value)),
            DiscountType::Fixed => min($subtotal, $this->value),
            DiscountType::FreeShipping, DiscountType::BuyXGetY => 0,
        };
    }

    /**
     * Discount amount for cart lines (cents), server-side only: targeted items, Buy X get Y.
     *
     * @param  iterable<array{product_id: ?int, price: int, quantity: int}>  $lines
     */
    public function amountForLines(iterable $lines): int
    {
        $lines = collect($lines)->filter(fn ($l) => (int) $l['quantity'] > 0)->values();
        $subtotal = (int) $lines->sum(fn ($l) => $l['price'] * $l['quantity']);
        $eligible = $lines->filter(fn ($l) => $this->targets($this->applies_to, $this->target_ids, $l['product_id'] ?? null));
        $eligibleSubtotal = (int) $eligible->sum(fn ($l) => $l['price'] * $l['quantity']);

        $amount = match ($this->type) {
            DiscountType::Percentage => Money::percent($eligibleSubtotal, $this->value),
            DiscountType::Fixed => min($eligibleSubtotal, $this->value),
            DiscountType::FreeShipping => 0,
            DiscountType::BuyXGetY => $this->buyXGetYAmount($lines, $eligible),
        };

        return max(0, min($subtotal, $amount));
    }

    private function buyXGetYAmount($lines, $buyLines): int
    {
        $x = max(1, (int) $this->buy_quantity);
        $y = max(1, (int) $this->get_quantity);
        $unitsOf = fn ($ls) => $ls->flatMap(fn ($l) => array_fill(0, (int) $l['quantity'], (int) $l['price']))->sort()->values();

        if (($this->get_applies_to ?? 'same') === 'same') {
            // Same items: every X + Y units, the Y cheapest are discounted.
            $units = $unitsOf($buyLines);
            $times = intdiv($units->count(), $x + $y);
            $getUnits = $units;
        } else {
            $getLines = $lines->filter(fn ($l) => $this->targets($this->get_applies_to, $this->get_target_ids, $l['product_id'] ?? null));
            $getUnits = $unitsOf($getLines);
            $times = min(intdiv($unitsOf($buyLines)->count(), $x), intdiv($getUnits->count(), $y));
        }
        if ($this->max_uses_per_order) {
            $times = min($times, $this->max_uses_per_order);
        }

        return (int) $getUnits->take($times * $y)->sum(fn ($price) => Money::percent($price, min(10000, $this->value)));
    }

    /** Is this product part of the target (all / collections / products)? */
    private function targets(?string $appliesTo, ?array $ids, ?int $productId): bool
    {
        if (! $appliesTo || $appliesTo === 'all') {
            return true;
        }
        if (! $productId) {
            return false;
        }
        $key = $appliesTo.':'.implode(',', $ids ?? []);
        $this->productIdsCache[$key] ??= $appliesTo === 'collections'
            ? DB::table('collection_product')->whereIn('collection_id', $ids ?? [])->distinct()->pluck('product_id')->map(fn ($id) => (int) $id)->all()
            : array_map('intval', $ids ?? []);

        return in_array($productId, $this->productIdsCache[$key], true);
    }

    /** Number of items the discount targets (for the minimum quantity). */
    public function eligibleQuantity(iterable $lines): int
    {
        return (int) collect($lines)->filter(fn ($l) => $this->targets($this->applies_to, $this->target_ids, $l['product_id'] ?? null))->sum('quantity');
    }

    /** Can be applied now to this subtotal / customer. Returns a French error or null. */
    public function rejectionFor(int $subtotal, ?string $email = null, ?iterable $lines = null): ?string
    {
        if ($this->status() !== 'active') {
            return 'Ce code promo n\'est pas valide.';
        }

        if ($this->minimum_subtotal && $subtotal < $this->minimum_subtotal) {
            return 'Ce code nécessite un minimum de '.Money::format($this->minimum_subtotal).'.';
        }

        if ($this->minimum_quantity && $lines !== null && $this->eligibleQuantity($lines) < $this->minimum_quantity) {
            return 'Ce code nécessite au moins '.$this->minimum_quantity.' article(s) éligible(s).';
        }

        if ($this->once_per_customer && $email && Order::query()->where('email', $email)->where('discount_code', $this->name())->whereNull('cancelled_at')->exists()) {
            return 'Ce code a déjà été utilisé.';
        }

        return null;
    }

    /**
     * Best automatic discount for these lines (largest amount; free shipping counts last).
     *
     * @param  iterable<array{product_id: ?int, price: int, quantity: int}>  $lines
     */
    public static function bestAutomatic(iterable $lines, ?string $email = null): ?self
    {
        $lines = collect($lines);
        $subtotal = (int) $lines->sum(fn ($l) => $l['price'] * $l['quantity']);
        $best = null;
        $bestAmount = -1;
        foreach (self::query()->automatic()->get() as $discount) {
            if ($discount->rejectionFor($subtotal, $email, $lines)) {
                continue;
            }
            $amount = $discount->type === DiscountType::FreeShipping ? 0 : $discount->amountForLines($lines);
            if ($amount === 0 && $discount->type !== DiscountType::FreeShipping) {
                continue;
            }
            if ($amount > $bestAmount) {
                [$best, $bestAmount] = [$discount, $amount];
            }
        }

        return $best;
    }
}
