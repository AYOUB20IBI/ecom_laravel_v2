<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A connected outside account (Google…). Tokens are encrypted and never shown back.
 *
 * @property array<string, string>|null $credentials
 */
class Integration extends Model
{
    protected $fillable = ['provider', 'credentials', 'settings', 'account_name', 'connected_at', 'user_id'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'settings' => 'array', 'connected_at' => 'datetime'];
    }

    public static function for(string $provider): self
    {
        return self::query()->firstOrNew(['provider' => $provider]);
    }

    public function isConnected(): bool
    {
        return $this->exists && $this->connected_at !== null && filled($this->credentials['refresh_token'] ?? null);
    }

    public function credential(string $key): ?string
    {
        return $this->credentials[$key] ?? null;
    }
}
