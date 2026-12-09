<?php

namespace App\Payments\Gateways;

use App\Models\Order;
use App\Models\PaymentProvider;
use App\Payments\Gateway;
use App\Payments\Gateways;
use App\Payments\PaymentException;
use App\Payments\PaymentRedirect;
use App\Payments\PaymentResult;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Payzone (Maroc), hosted payment page « Paywall »: a JSON payload signed with the secret key
 * (SHA-256 of key + payload) is posted to the paywall; Payzone calls back the store with a body
 * signed by HMAC-SHA256 with the notification key (header X-Callback-Signature).
 * The keys and the paywall address are given by Payzone with the merchant contract.
 */
class Payzone implements Gateway
{
    public const DEFAULT_PAYWALL = [
        'test' => 'https://payment-sandbox.payzone.ma/pwthree/launch',
        'live' => 'https://payment.payzone.ma/pwthree/launch',
    ];

    public function credentialFields(): array
    {
        return [
            'merchant_account' => ['Compte marchand', false, 'Nom du compte marchand (merchant account) donné par Payzone.'],
            'secret_key' => ['Clé secrète du Paywall', true, 'Sert à signer les demandes de paiement.'],
            'notification_key' => ['Clé de notification', true, 'Sert à vérifier les notifications de Payzone.'],
            'paywall_url' => ['Adresse du Paywall', false, 'Laissez vide pour l\'adresse par défaut du mode choisi, ou collez celle donnée par Payzone.'],
        ];
    }

    public function supportsOAuth(): bool
    {
        return false; // Payzone gives the keys with the contract: no sign-in button.
    }

    public function verify(PaymentProvider $provider): string
    {
        foreach (['merchant_account' => 'le compte marchand', 'secret_key' => 'la clé secrète', 'notification_key' => 'la clé de notification'] as $key => $label) {
            if (! $provider->credential($key)) {
                throw new PaymentException('Saisissez '.$label.'.');
            }
        }
        if (! preg_match('/^[A-Za-z0-9_.-]{2,80}$/', (string) $provider->credential('merchant_account'))) {
            throw new PaymentException('Compte marchand invalide.');
        }
        $url = $this->paywallUrl($provider);
        if (! str_starts_with($url, 'https://')) {
            throw new PaymentException('L\'adresse du Paywall doit commencer par https://.');
        }

        // Payzone has no public endpoint to test the keys: they are checked at the first payment.
        return 'Compte marchand '.$provider->credential('merchant_account');
    }

    public function paywallUrl(PaymentProvider $provider): string
    {
        return $provider->credential('paywall_url') ?: self::DEFAULT_PAYWALL[$provider->mode === 'live' ? 'live' : 'test'];
    }

    public function start(PaymentProvider $provider, Order $order, string $returnUrl, string $cancelUrl): PaymentRedirect
    {
        if (Gateways::storeCurrency() !== 'MAD') {
            throw new PaymentException('Payzone encaisse uniquement en dirhams (MAD).');
        }
        $address = $order->shipping_address ?? [];

        $payload = json_encode([
            'merchantAccount' => $provider->credential('merchant_account'),
            'timestamp' => now()->timestamp,
            'skin' => 'vps-1-vue',
            'customerId' => (string) ($order->customer_id ?: $order->email ?: $order->id),
            'customerCountry' => (string) ($address['country'] ?? 'MA'),
            'customerLocale' => 'fr_FR',
            'customerName' => Str::limit(trim(($address['first_name'] ?? '').' '.($address['last_name'] ?? '')), 100, ''),
            'customerEmail' => (string) $order->email,
            'chargeId' => (string) $order->id,
            'orderId' => (string) $order->id,
            'price' => Gateways::decimal($order->total),
            'currency' => 'MAD',
            'description' => 'Commande '.$order->name(),
            'mode' => 'DEEP_LINK',
            'paymentMethod' => 'CREDIT_CARD',
            'showPaymentProfiles' => 'false',
            'callbackUrl' => route('payments.webhook', 'payzone'),
            'successUrl' => $returnUrl,
            'failureUrl' => $cancelUrl,
            'cancelUrl' => $cancelUrl,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return new PaymentRedirect($this->paywallUrl($provider), 'POST', [
            'payload' => $payload,
            'signature' => self::sign((string) $provider->credential('secret_key'), $payload),
        ]);
    }

    public static function sign(string $secretKey, string $payload): string
    {
        return hash('sha256', $secretKey.$payload);
    }

    public function confirmReturn(PaymentProvider $provider, Order $order, Request $request): ?PaymentResult
    {
        return null; // The return URL is not signed: the payment is confirmed by the notification only.
    }

    public function webhook(PaymentProvider $provider, Request $request): ?PaymentResult
    {
        $key = (string) $provider->credential('notification_key');
        $signature = strtolower((string) $request->header('X-Callback-Signature'));
        if ($key === '' || $signature === '' || ! hash_equals(hash_hmac('sha256', $request->getContent(), $key), $signature)) {
            throw new PaymentException('Signature Payzone invalide.');
        }

        $data = json_decode($request->getContent(), true) ?: [];
        $orderId = (int) ($data['orderId'] ?? $data['chargeId'] ?? 0);
        $reference = (string) ($data['id'] ?? $data['transactionId'] ?? $data['transactions'][0]['id'] ?? '');
        if (! $orderId || $reference === '') {
            return null;
        }

        // The amount is the one of our signed payload: it is not compared again (its format in the notification is not documented publicly).
        return new PaymentResult(
            orderId: $orderId,
            reference: $reference,
            paid: strtoupper((string) ($data['status'] ?? '')) === 'CHARGED',
            amount: null,
            currency: 'MAD',
            data: ['status' => $data['status'] ?? null],
        );
    }
}
