<?php

namespace App\Models;

use App\Casts\Cents;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property int $amount */
class GiftCardTransaction extends Model
{
    protected $fillable = ['gift_card_id', 'amount', 'note', 'order_id', 'user_id'];

    protected function casts(): array
    {
        return ['amount' => Cents::class];
    }

    public function giftCard(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
