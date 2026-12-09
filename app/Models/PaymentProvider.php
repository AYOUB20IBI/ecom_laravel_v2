<?php

namespace App\Models;

use App\Payments\Gateway;
use App\Payments\Gateways;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One way to pay (Paramètres › Paiements): « cod » (paiement à la livraison) or an online
 * gateway (stripe, paypal, payzone). Keys are stored encrypted and never sent back to the browser.
 */
class PaymentProvider extends Model
{
    protected $fillable = [
        'provider', 'is_active', 'mode', 'connection', 'credentials', 'settings', 'account_name', 'verified_at', 'position', 'user_id',
    ];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'credentials' => 'encrypted:array',
            'settings' => 'array',
            'verified_at' => 'datetime',
        ];
    }

    /** The row of a method (created empty the first time). */
    public static function for(string $provider): self
    {
        abort_unless(array_key_exists($provider, Gateways::ALL), 404);

        return self::query()->firstOrCreate(['provider' => $provider], [
            'is_active' => false,
            'mode' => 'test',
            'position' => array_search($provider, array_keys(Gateways::ALL), true),
        ]);
    }

    /** Active online gateways, in the admin's order. */
    public function scopeActiveOnline(Builder $query): void
    {
        $query->where('is_active', true)->where('provider', '!=', 'cod')->whereNotNull('verified_at')->orderBy('position');
    }

    public function isCashOnDelivery(): bool
    {
        return $this->provider === 'cod';
    }

    public function gateway(): ?Gateway
    {
        return Gateways::make($this->provider);
    }

    public function label(): string
    {
        return Gateways::label($this->provider);
    }

    public function credential(string $key): ?string
    {
        $value = $this->credentials[$key] ?? null;

        return $value === null || $value === '' ? null : (string) $value;
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return $this->settings[$key] ?? $default;
    }

    public function isConnected(): bool
    {
        return $this->isCashOnDelivery() || ($this->verified_at !== null && ! empty($this->credentials));
    }

    public function isLive(): bool
    {
        return $this->mode === 'live';
    }

    public function statusLabel(): string
    {
        return match (true) {
            ! $this->isConnected() => 'Non connecté',
            ! $this->is_active => 'Désactivé',
            ! $this->isCashOnDelivery() && ! $this->isLive() => 'Actif · mode test',
            default => 'Actif',
        };
    }

    public function statusTone(): string
    {
        return match (true) {
            ! $this->isConnected() => 'neutral',
            ! $this->is_active => 'neutral',
            ! $this->isCashOnDelivery() && ! $this->isLive() => 'attention',
            default => 'success',
        };
    }
}
