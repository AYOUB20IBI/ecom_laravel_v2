<?php

namespace App\Payments;

use App\Models\Order;
use App\Models\PaymentProvider;
use Illuminate\Http\Request;

/** An online payment gateway (Stripe, PayPal, Payzone): checks the keys, starts a payment, reads its confirmations. */
interface Gateway
{
    /**
     * Fields typed in « Saisir les clés manuellement ». name => [label, secret, help].
     *
     * @return array<string, array{0: string, 1: bool, 2: string}>
     */
    public function credentialFields(): array;

    /** Can the « Se connecter avec … » button be used (platform keys present in .env)? */
    public function supportsOAuth(): bool;

    /**
     * Checks the keys against the gateway. Returns the account's name.
     *
     * @throws PaymentException
     */
    public function verify(PaymentProvider $provider): string;

    /**
     * Starts the payment of an order: where to send the customer.
     *
     * @throws PaymentException
     */
    public function start(PaymentProvider $provider, Order $order, string $returnUrl, string $cancelUrl): PaymentRedirect;

    /** The customer is back on the store: confirms the payment when the gateway allows it (null = wait for the webhook). */
    public function confirmReturn(PaymentProvider $provider, Order $order, Request $request): ?PaymentResult;

    /** A notification from the gateway (null = not a payment we act on). Throws when it is not authentic. */
    public function webhook(PaymentProvider $provider, Request $request): ?PaymentResult;
}
