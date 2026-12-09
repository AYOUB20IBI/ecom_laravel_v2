<?php

namespace App\Casts;

use App\Support\Money;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * decimal(10,2) column ⇄ integer cents (CLAUDE.md, règle 9: never float).
 *
 * @implements CastsAttributes<int|null, int|null>
 */
class Cents implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?int
    {
        return $value === null ? null : Money::toCents((string) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : Money::toDecimal((int) $value);
    }
}
