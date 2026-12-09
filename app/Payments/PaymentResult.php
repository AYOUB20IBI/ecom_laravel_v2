<?php

namespace App\Payments;

/** A payment confirmed (or refused) by a gateway, for one of our orders. Amount in the gateway's currency, in cents. */
final class PaymentResult
{
    public function __construct(
        public readonly int $orderId,
        public readonly string $reference,
        public readonly bool $paid,
        public readonly ?int $amount,
        public readonly string $currency,
        public readonly array $data = [],
    ) {}
}
