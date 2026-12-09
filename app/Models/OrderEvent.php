<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderEvent extends Model
{
    public const TYPES = ['placed', 'paid', 'fulfilled', 'refunded', 'cancelled', 'archived', 'unarchived', 'email_sent', 'comment', 'edited', 'return', 'confirmation'];

    protected $fillable = ['order_id', 'user_id', 'type', 'message'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
