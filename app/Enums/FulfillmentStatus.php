<?php

namespace App\Enums;

enum FulfillmentStatus: string
{
    case Unfulfilled = 'unfulfilled';
    case Fulfilled = 'fulfilled';

    public function label(): string
    {
        return match ($this) {
            self::Unfulfilled => 'Non traitée',
            self::Fulfilled => 'Traitée',
        };
    }

    public function tone(): string
    {
        return $this === self::Unfulfilled ? 'attention' : 'neutral';
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
