<?php

namespace App\Support\Spreadsheet;

use Stringable;

/** A value Excel must keep as text (phone « 0612… », SKU, code): no lost leading zero. */
final class Text implements Stringable
{
    public function __construct(public readonly string $value) {}

    public static function of(?string $value): self|string
    {
        return $value === null || $value === '' ? '' : new self($value);
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
