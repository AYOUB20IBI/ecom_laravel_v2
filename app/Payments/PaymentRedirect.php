<?php

namespace App\Payments;

/** Where the customer goes to pay: a link (Stripe, PayPal) or a form posted to the gateway (Payzone). */
final class PaymentRedirect
{
    /** @param  array<string, string>  $fields */
    public function __construct(
        public readonly string $url,
        public readonly string $method = 'GET',
        public readonly array $fields = [],
    ) {}
}
