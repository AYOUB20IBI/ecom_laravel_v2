<?php

namespace App\Models;

use App\Actions\CalculateTotals;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * Commande brouillon créée par l'équipe. Les prix ne sont jamais stockés ici:
 * ils sont relus dans product_variants à chaque calcul (CLAUDE.md, règle 1).
 */
class DraftOrder extends Model
{
    protected $fillable = ['customer_id', 'email', 'phone', 'items', 'discount_code', 'shipping_address', 'note', 'status', 'order_id', 'user_id', 'completed_at'];

    protected $attributes = ['status' => 'open', 'items' => '[]'];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'shipping_address' => 'array',
            'completed_at' => 'datetime',
        ];
    }

    public function name(): string
    {
        return '#D'.$this->id;
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Lines with their live variant (null when the variant was deleted).
     *
     * @return Collection<int, array{variant_id:int, quantity:int, variant:?ProductVariant}>
     */
    public function lines(?Collection $variants = null): Collection
    {
        $items = collect($this->items ?? []);
        $variants ??= ProductVariant::query()->with(['product' => fn ($q) => $q->withTrashed()->with('images'), 'image'])
            ->whereIn('id', $items->pluck('variant_id'))->get()->keyBy('id');

        return $items->map(fn ($item) => [
            'variant_id' => (int) $item['variant_id'],
            'quantity' => (int) $item['quantity'],
            'variant' => $variants->get($item['variant_id']),
        ])->values();
    }

    /** Server-side totals for the current lines (cents). */
    public function totals(?Collection $lines = null, ?Discount $discount = null, ?CalculateTotals $calculator = null): array
    {
        $lines ??= $this->lines();
        $discount ??= $this->discount_code ? Discount::query()->where('code', $this->discount_code)->first() : null;

        $priced = $lines->filter(fn ($l) => $l['variant'])->map(fn ($l) => [
            'product_id' => $l['variant']->product_id,
            'price' => $l['variant']->price,
            'quantity' => $l['quantity'],
            'weight_grams' => $l['variant']->weight_grams,
        ])->values()->all();

        // No code: the best automatic discount applies.
        if (! $discount && ! $this->discount_code && $priced !== []) {
            $discount = Discount::bestAutomatic($priced, $this->email ? mb_strtolower($this->email) : null);
        }

        $address = $this->shipping_address ?? [];

        return ($calculator ?? app(CalculateTotals::class))->handle($priced, $discount, [
            'country' => $address['country'] ?? 'MA',
            'city' => $address['city'] ?? null,
        ]);
    }
}
