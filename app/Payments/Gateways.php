<?php

namespace App\Payments;

use App\Models\Setting;
use App\Payments\Gateways\PayPal;
use App\Payments\Gateways\Payzone;
use App\Payments\Gateways\Stripe;
use App\Support\Money;

/** The payment methods the store knows. */
final class Gateways
{
    /** key => [label, description, gateway class (null = manual)]. */
    public const ALL = [
        'cod' => ['Paiement à la livraison', 'Le client paie en espèces au livreur. Votre équipe confirme la commande par téléphone.', null],
        'stripe' => ['Stripe', 'Cartes bancaires (Visa, Mastercard…), Apple Pay et Google Pay.', Stripe::class],
        'paypal' => ['PayPal', 'Compte PayPal ou carte via PayPal.', PayPal::class],
        'payzone' => ['Payzone', 'Cartes bancaires marocaines et internationales (CMI), en dirhams.', Payzone::class],
    ];

    public static function make(string $provider): ?Gateway
    {
        $class = self::ALL[$provider][2] ?? null;

        return $class ? app($class) : null;
    }

    public static function label(string $provider): string
    {
        return self::ALL[$provider][0] ?? $provider;
    }

    /** Store currency, upper case (MAD). */
    public static function storeCurrency(): string
    {
        return strtoupper((string) (Setting::get('store.currency') ?: 'MAD'));
    }

    /**
     * Converts cents with a rate typed as a decimal (« 0.092 » = 1 MAD → 0.092 EUR), integers only.
     */
    public static function convert(int $cents, string $rate): int
    {
        if (! preg_match('/^(\d{1,6})(?:[.,](\d{1,6}))?$/', trim($rate), $m)) {
            throw new PaymentException('Taux de conversion invalide.');
        }
        $micro = (int) $m[1] * 1_000_000 + (int) str_pad($m[2] ?? '', 6, '0');

        return intdiv($cents * $micro + 500_000, 1_000_000);
    }

    /** 12345 → « 123.45 » (decimal string the gateways expect). */
    public static function decimal(int $cents): string
    {
        return Money::toDecimal($cents);
    }
}
