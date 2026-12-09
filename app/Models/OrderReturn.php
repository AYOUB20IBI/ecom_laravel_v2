<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Retour ou échange d'une commande traitée: Demandé → Reçu (remise en stock) → Clôturé.
 * Un échange crée, à la clôture, une nouvelle commande avec les articles de remplacement.
 */
class OrderReturn extends Model
{
    public const TYPES = ['return' => 'Retour', 'exchange' => 'Échange'];

    public const STATUSES = ['requested' => 'Demandé', 'received' => 'Reçu', 'closed' => 'Clôturé', 'cancelled' => 'Annulé'];

    public const REASONS = [
        'Taille trop petite', 'Taille trop grande', 'Article défectueux', 'Article non conforme',
        'Ne correspond pas à la description', 'Changement d\'avis', 'Autre',
    ];

    protected $fillable = [
        'order_id', 'sequence', 'type', 'status', 'items', 'exchange_items', 'reason', 'note', 'restocked',
        'exchange_order_id', 'user_id', 'received_at', 'closed_at',
    ];

    protected $attributes = ['type' => 'return', 'status' => 'requested'];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'exchange_items' => 'array',
            'restocked' => 'boolean',
            'received_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function name(): string
    {
        $number = $this->relationLoaded('order') ? $this->order?->number : Order::query()->whereKey($this->order_id)->value('number');

        return '#'.$number.'-R'.$this->sequence;
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function exchangeOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'exchange_order_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isExchange(): bool
    {
        return $this->type === 'exchange';
    }

    /** Still counts against the returnable quantity (not cancelled). */
    public function isActive(): bool
    {
        return $this->status !== 'cancelled';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            'requested' => 'attention',
            'received' => 'info',
            'closed' => 'neutral',
            default => 'neutral',
        };
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function quantity(): int
    {
        return (int) collect($this->items)->sum('quantity');
    }
}
