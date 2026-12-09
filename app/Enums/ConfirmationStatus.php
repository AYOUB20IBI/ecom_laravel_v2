<?php

namespace App\Enums;

/** Confirmation of a cash-on-delivery order by phone / WhatsApp, before shipping. */
enum ConfirmationStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Unreachable = 'unreachable';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'À confirmer',
            self::Confirmed => 'Confirmée',
            self::Unreachable => 'Injoignable',
            self::Declined => 'Annulée par le client',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Confirmed => 'success',
            self::Unreachable => 'critical',
            self::Declined => 'neutral',
        };
    }

    /** Still to be handled by the team. */
    public function isOpen(): bool
    {
        return $this === self::Pending || $this === self::Unreachable;
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
