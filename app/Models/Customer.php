<?php

namespace App\Models;

use App\Casts\Cents;
use App\Models\Concerns\HasMetafields;
use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Store customer (guard `customer`). password null = guest checkout.
 *
 * @property int $total_spent cents
 */
class Customer extends Authenticatable
{
    use HasFactory, HasMetafields, Notifiable;

    protected $fillable = [
        'first_name', 'last_name', 'email', 'phone', 'password', 'accepts_marketing', 'note', 'tags', 'is_disabled',
    ];

    protected $attributes = ['accepts_marketing' => false, 'is_disabled' => false, 'orders_count' => 0, 'total_spent' => '0.00'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'accepts_marketing' => 'boolean',
            'is_disabled' => 'boolean',
            'tags' => 'array',
            'orders_count' => 'integer',
            'total_spent' => Cents::class,
        ];
    }

    public function name(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->latest('placed_at');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function defaultAddress(): HasOne
    {
        return $this->hasOne(CustomerAddress::class)->where('is_default', true);
    }

    /** Recompute orders_count / total_spent from non-cancelled orders. */
    public function refreshStats(): void
    {
        $row = $this->orders()->reorder()->whereNull('cancelled_at')
            ->selectRaw('COUNT(*) as c, COALESCE(SUM(total - refunded_total), 0) as s')->first();

        $this->forceFill(['orders_count' => (int) $row->c, 'total_spent' => Money::toCents((string) $row->s)])->saveQuietly();
    }
}
