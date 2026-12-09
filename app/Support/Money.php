<?php

namespace App\Support;

use App\Models\Setting;
use InvalidArgumentException;

/** Money helpers. Amounts are integers in cents everywhere in PHP. */
class Money
{
    /** "12.5" | "12,50" | "1 200,00" → 1250 / 120000 (string parsing, no float). */
    public static function toCents(string|int|null $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        if (is_int($value)) {
            return $value * 100;
        }

        $value = str_replace([' ', "\u{00A0}", "\u{202F}"], '', trim($value));
        $value = str_replace(',', '.', $value);

        if (! preg_match('/^(-)?(\d+)(?:\.(\d{0,2})\d*)?$/', $value, $m)) {
            throw new InvalidArgumentException("Montant invalide: {$value}");
        }

        $cents = ((int) $m[2]) * 100 + (int) str_pad($m[3] ?? '', 2, '0');

        return $m[1] === '-' ? -$cents : $cents;
    }

    /** 1250 → "12.50" (for decimal columns and form inputs). */
    public static function toDecimal(?int $cents): string
    {
        $cents ??= 0;
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return $sign.intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /** 125000 → "1 250,00 MAD" */
    public static function format(?int $cents, ?string $currency = null): string
    {
        $cents ??= 0;
        $currency ??= Setting::get('store.currency', 'MAD');
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);
        $units = number_format(intdiv($abs, 100), 0, ',', "\u{202F}");

        return $sign.$units.','.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT).' '.$currency;
    }

    /** Percentage of an amount, rounded half up. $basisPoints: 2000 = 20%. */
    public static function percent(int $cents, int $basisPoints): int
    {
        return intdiv($cents * $basisPoints + 5000, 10000);
    }

    /** Validation rule for a money input (max 99 999 999,99). */
    public static function rule(bool $nullable = false): array
    {
        return [$nullable ? 'nullable' : 'required', 'regex:/^\d{1,8}([.,]\d{1,2})?$/'];
    }
}
