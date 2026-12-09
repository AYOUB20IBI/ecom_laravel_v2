<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerAddress extends Model
{
    use HasFactory;

    protected $fillable = ['customer_id', 'first_name', 'last_name', 'phone', 'address1', 'address2', 'city', 'zip', 'country', 'is_default'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** Snapshot stored on orders. */
    public function toSnapshot(): array
    {
        return $this->only(['first_name', 'last_name', 'phone', 'address1', 'address2', 'city', 'zip', 'country']);
    }
}
