<?php

namespace App\Models;

use App\Casts\Cents;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Carte cadeau. Only the hash of the code is stored (the full code is shown once, at creation);
 * the balance only moves through App\Actions\GiftCards\AdjustGiftCard (transactions).
 *
 * @property int $initial_value
 * @property int $balance
 */
class GiftCard extends Model
{
    public const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no 0/O, 1/I

    protected $fillable = ['code_hash', 'last_characters', 'initial_value', 'balance', 'customer_id', 'note', 'expires_on', 'disabled_at', 'user_id'];

    protected function casts(): array
    {
        return [
            'initial_value' => Cents::class,
            'balance' => Cents::class,
            'expires_on' => 'date',
            'disabled_at' => 'datetime',
        ];
    }

    /** 16 characters, shown as XXXX XXXX XXXX XXXX. */
    public static function generateCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 16; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (self::query()->where('code_hash', self::hash($code))->exists());

        return $code;
    }

    public static function normalize(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
    }

    public static function hash(string $code): string
    {
        return hash('sha256', self::normalize($code));
    }

    public static function format(string $code): string
    {
        return trim(chunk_split(self::normalize($code), 4, ' '));
    }

    public static function findByCode(string $code): ?self
    {
        return self::query()->where('code_hash', self::hash($code))->first();
    }

    public function lastCharacters(): string
    {
        return (string) $this->last_characters;
    }

    public function maskedCode(): string
    {
        return '•••• •••• •••• '.$this->last_characters;
    }

    /** active | disabled | expired | used */
    public function status(): string
    {
        return match (true) {
            $this->disabled_at !== null => 'disabled',
            $this->expires_on && $this->expires_on->endOfDay()->isPast() => 'expired',
            $this->balance <= 0 => 'used',
            default => 'active',
        };
    }

    public function statusLabel(): string
    {
        return ['active' => 'Active', 'disabled' => 'Désactivée', 'expired' => 'Expirée', 'used' => 'Épuisée'][$this->status()];
    }

    public function statusTone(): string
    {
        return ['active' => 'success', 'disabled' => 'neutral', 'expired' => 'neutral', 'used' => 'neutral'][$this->status()];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(GiftCardTransaction::class)->latest('id');
    }
}
