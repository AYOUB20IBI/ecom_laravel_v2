<?php

namespace App\Models;

use App\Casts\Cents;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Refund extends Model
{
    protected $fillable = ['order_id', 'amount', 'restock', 'items', 'reason', 'user_id'];

    protected function casts(): array
    {
        return ['amount' => Cents::class, 'restock' => 'boolean', 'items' => 'array'];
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
