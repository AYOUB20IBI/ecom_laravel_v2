<?php

namespace App\Actions;

use App\Enums\DiscountType;
use App\Models\Discount;
use App\Models\Setting;
use App\Models\ShippingRate;
use App\Models\ShippingZone;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Server-side totals (CLAUDE.md, règle 1). Every amount is integer cents.
 * subtotal → remise → livraison (zone + poids) → TVA → total.
 */
class CalculateTotals
{
    /** Zones are loaded once per instance (lists compute many totals). */
    private ?Collection $zones = null;

    /**
     * @param  list<array{price:int, quantity:int, weight_grams:?int, product_id?:?int}>  $lines  (with product_id, targeted / Buy X get Y discounts are computed per item)
     * @param  array{country?:string, city?:?string}  $address
     * @return array{subtotal:int, discount_total:int, discount_code:?string, discount_id:?int, shipping_title:?string, shipping_total:int, tax_total:int, total:int, weight_grams:int, shipping_available:bool}
     */
    public function handle(array $lines, ?Discount $discount = null, array $address = []): array
    {
        $subtotal = 0;
        $weight = 0;
        foreach ($lines as $line) {
            $subtotal += $line['price'] * $line['quantity'];
            $weight += ($line['weight_grams'] ?? 0) * $line['quantity'];
        }

        $byLine = $lines !== [] && array_key_exists('product_id', $lines[0]);
        $discountTotal = $discount ? ($byLine ? $discount->amountForLines($lines) : $discount->amountFor($subtotal)) : 0;
        $afterDiscount = $subtotal - $discountTotal;

        $rate = $this->shippingRate($address['country'] ?? 'MA', $address['city'] ?? null, $afterDiscount, $weight);
        $shippingTotal = $rate?->price ?? 0;
        if ($discount?->type === DiscountType::FreeShipping) {
            $shippingTotal = 0;
        }

        [$taxTotal, $total] = $this->taxAndTotal($afterDiscount + $shippingTotal);

        return [
            'subtotal' => $subtotal,
            'discount_total' => $discountTotal,
            'discount_code' => $discount?->name(),
            'discount_id' => $discount?->id,
            'shipping_title' => $rate?->name,
            'shipping_total' => $shippingTotal,
            'tax_total' => $taxTotal,
            'total' => $total,
            'weight_grams' => $weight,
            'shipping_available' => $rate !== null,
        ];
    }

    /**
     * VAT of an amount (after discount, with shipping) and the total the customer pays.
     *
     * @return array{0: int, 1: int} tax, total
     */
    public function taxAndTotal(int $taxable): array
    {
        $taxes = Setting::group('taxes');
        $basisPoints = (int) round(((float) $taxes['rate']) * 100);

        if ($taxes['prices_include_tax']) {
            // Tax already inside the price: taxable × rate / (1 + rate), rounded half up.
            $tax = $basisPoints > 0 ? intdiv($taxable * $basisPoints + intdiv(10000 + $basisPoints, 2), 10000 + $basisPoints) : 0;

            return [$tax, $taxable];
        }

        $tax = Money::percent($taxable, $basisPoints);

        return [$tax, $taxable + $tax];
    }

    /** Cheapest applicable rate; a zone that lists the city wins over a country-wide zone. */
    public function shippingRate(string $country, ?string $city, int $subtotal, int $weightGrams): ?ShippingRate
    {
        $this->zones ??= ShippingZone::query()->with('rates')->get();

        $zones = $this->zones
            ->filter(fn (ShippingZone $zone) => $zone->covers($country, $city))
            ->sortByDesc(fn (ShippingZone $zone) => empty($zone->cities) ? 0 : 1);

        foreach ($zones as $zone) {
            $rate = $zone->rates->filter(fn (ShippingRate $r) => $r->appliesTo($subtotal, $weightGrams))->sortBy('price')->first();
            if ($rate) {
                return $rate;
            }
        }

        return null;
    }
}
