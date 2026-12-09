<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/** « Du / Au » date filter: strict Y-m-d, from ≤ to, not in the future, at most 366 days. */
class DateRange
{
    public const MAX_DAYS = 366;

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable}|null */
    public static function parse(?string $from, ?string $to): ?array
    {
        if (! self::isDate($from) || ! self::isDate($to)) {
            return null;
        }

        $start = CarbonImmutable::createFromFormat('!Y-m-d', $from);
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $to);

        if ($start->gt($end) || $end->gt(today()) || $start->diffInDays($end) >= self::MAX_DAYS) {
            return null;
        }

        return [$start, $end];
    }

    private static function isDate(?string $value): bool
    {
        return is_string($value)
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1
            && Carbon::canBeCreatedFromFormat($value, 'Y-m-d')
            && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4));
    }

    /** "1 – 7 déc. 2026" */
    public static function label(CarbonImmutable $from, CarbonImmutable $to): string
    {
        if ($from->isSameDay($to)) {
            return $from->translatedFormat('j M Y');
        }

        return ($from->isSameYear($to) ? $from->translatedFormat($from->isSameMonth($to) ? 'j' : 'j M') : $from->translatedFormat('j M Y'))
            .' – '.$to->translatedFormat('j M Y');
    }
}
