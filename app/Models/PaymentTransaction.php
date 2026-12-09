<?php

namespace App\Models;

use App\Casts\Cents;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A payment received (or refused) from a gateway; unique per provider + reference, so a webhook sent twice counts once. */
class PaymentTransaction extends Model
{
    protected $fillable = ['order_id', 'provider', 'kind', 'status', 'amount', 'currency', 'reference', 'data'];

    protected function casts(): array
    {
        return [
            'amount' => Cents::class,
            'data' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
