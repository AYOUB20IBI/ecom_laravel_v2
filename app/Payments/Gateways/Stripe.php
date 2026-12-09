<?php

namespace App\Payments\Gateways;

use App\Models\Order;
use App\Models\PaymentProvider;
use App\Payments\Gateway;
use App\Payments\Gateways;
use App\Payments\PaymentException;
use App\Payments\PaymentRedirect;
use App\Payments\PaymentResult;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Stripe Checkout through the REST API (no SDK). Keys: secret key (sk_… or rk_…), publishable key,
 * webhook signing secret (whsec_…). « Se connecter avec Stripe » uses Stripe Connect OAuth when the
 * platform keys are in .env (STRIPE_CONNECT_CLIENT_ID, STRIPE_PLATFORM_SECRET).
 */
class Stripe implements Gateway
{
    public const API = 'https://api.stripe.com/v1';

    private const WEBHOOK_TOLERANCE = 300;

    public function credentialFields(): array
    {
        return [
            'publishable_key' => ['Clé publiable', false, 'Commence par pk_test_ ou pk_live_.'],
            'secret_key' => ['Clé secrète', true, 'Commence par sk_test_, sk_live_ ou rk_ (clé restreinte).'],
            'webhook_secret' => ['Secret du webhook', true, 'Commence par whsec_ : Développeurs › Webhooks, à l\'adresse indiquée ci-dessous.'],
        ];
    }

    public function supportsOAuth(): bool
    {
        return filled(config('services.stripe.connect_client_id')) && filled(config('services.stripe.platform_secret'));
    }

    /** Stripe Connect: page where the merchant signs in and accepts. */
    public static function authorizeUrl(string $state, string $redirectUri): string
    {
        return 'https://connect.stripe.com/oauth/authorize?'.http_build_query([
            'response_type' => 'code',
            'client_id' => config('services.stripe.connect_client_id'),
            'scope' => 'read_write',
            'state' => $state,
            'redirect_uri' => $redirectUri,
        ]);
    }

    /**
     * Exchanges the code for the connected account's keys.
     *
     * @return array{credentials: array<string, string>, mode: string}
     */
    public function exchangeCode(string $code): array
    {
        $response = Http::asForm()->timeout(20)
            ->post('https://connect.stripe.com/oauth/token', [
                'client_secret' => config('services.stripe.platform_secret'),
                'code' => $code,
                'grant_type' => 'authorization_code',
            ]);
        if ($response->failed() || ! $response->json('access_token')) {
            throw new PaymentException('Stripe a refusé la connexion : '.Str::limit((string) ($response->json('error_description') ?: 'réessayez.'), 150));
        }

        return [
            'credentials' => [
                'secret_key' => (string) $response->json('access_token'),
                'publishable_key' => (string) $response->json('stripe_publishable_key'),
                'account_id' => (string) $response->json('stripe_user_id'),
            ],
            'mode' => $response->json('livemode') ? 'live' : 'test',
        ];
    }

    public function verify(PaymentProvider $provider): string
    {
        $secret = (string) $provider->credential('secret_key');
        if (! preg_match('/^(sk|rk)_(test|live)_[A-Za-z0-9]+$/', $secret, $m)) {
            throw new PaymentException('Clé secrète invalide : elle commence par sk_test_, sk_live_ ou rk_.');
        }
        if ($m[2] !== $provider->mode) {
            throw new PaymentException($provider->mode === 'live' ? 'Mode réel : utilisez une clé sk_live_.' : 'Mode test : utilisez une clé sk_test_.');
        }
        $publishable = (string) $provider->credential('publishable_key');
        if ($publishable !== '' && ! str_starts_with($publishable, 'pk_'.$provider->mode.'_')) {
            throw new PaymentException('La clé publiable ne correspond pas au mode choisi.');
        }

        $account = $this->call($this->client($provider)->get(self::API.'/account'));

        return (string) ($account['settings']['dashboard']['display_name'] ?? $account['business_profile']['name'] ?? $account['email'] ?? $account['id'] ?? 'Compte Stripe');
    }

    public function start(PaymentProvider $provider, Order $order, string $returnUrl, string $cancelUrl): PaymentRedirect
    {
        $session = $this->call($this->client($provider)->asForm()->post(self::API.'/checkout/sessions', [
            'mode' => 'payment',
            'client_reference_id' => (string) $order->id,
            'customer_email' => $order->email ?: null,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => strtolower(Gateways::storeCurrency()),
                    'unit_amount' => $order->total,
                    'product_data' => ['name' => 'Commande '.$order->name()],
                ],
            ]],
            'metadata' => ['order_id' => (string) $order->id],
            'payment_intent_data' => ['metadata' => ['order_id' => (string) $order->id]],
            'success_url' => $returnUrl.(str_contains($returnUrl, '?') ? '&' : '?').'session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $cancelUrl,
        ]));

        if (empty($session['url'])) {
            throw new PaymentException('Stripe n\'a pas renvoyé de page de paiement.');
        }

        return new PaymentRedirect($session['url']);
    }

    public function confirmReturn(PaymentProvider $provider, Order $order, Request $request): ?PaymentResult
    {
        $id = (string) $request->query('session_id', '');
        if (! preg_match('/^cs_[A-Za-z0-9_]+$/', $id)) {
            return null;
        }

        return $this->result($this->call($this->client($provider)->get(self::API.'/checkout/sessions/'.$id)));
    }

    public function webhook(PaymentProvider $provider, Request $request): ?PaymentResult
    {
        $secret = (string) $provider->credential('webhook_secret');
        if ($secret === '' || ! self::validSignature($request->getContent(), (string) $request->header('Stripe-Signature'), $secret)) {
            throw new PaymentException('Signature Stripe invalide.');
        }

        $event = json_decode($request->getContent(), true) ?: [];
        if (! in_array($event['type'] ?? '', ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
            return null;
        }

        return $this->result($event['data']['object'] ?? []);
    }

    /** « Stripe-Signature: t=…,v1=… »: HMAC-SHA256 of « t.body », 5 minutes of tolerance. */
    public static function validSignature(string $payload, string $header, string $secret, ?int $now = null): bool
    {
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't') {
                $timestamp = (int) $value;
            } elseif ($key === 'v1') {
                $signatures[] = $value;
            }
        }
        if (! $timestamp || $signatures === [] || abs(($now ?? time()) - $timestamp) > self::WEBHOOK_TOLERANCE) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    private function result(array $session): ?PaymentResult
    {
        $orderId = (int) ($session['metadata']['order_id'] ?? $session['client_reference_id'] ?? 0);
        if (! $orderId || empty($session['id'])) {
            return null;
        }

        return new PaymentResult(
            orderId: $orderId,
            reference: (string) $session['id'],
            paid: ($session['payment_status'] ?? '') === 'paid',
            amount: isset($session['amount_total']) ? (int) $session['amount_total'] : null,
            currency: strtoupper((string) ($session['currency'] ?? '')),
            data: ['payment_intent' => $session['payment_intent'] ?? null, 'customer_email' => $session['customer_details']['email'] ?? null],
        );
    }

    private function client(PaymentProvider $provider): PendingRequest
    {
        return Http::withToken((string) $provider->credential('secret_key'))->acceptJson()->timeout(20);
    }

    /** @return array<string, mixed> */
    private function call(Response $response): array
    {
        if ($response->status() === 401) {
            throw new PaymentException('Stripe a refusé la clé secrète.');
        }
        if ($response->failed()) {
            throw new PaymentException('Erreur Stripe : '.Str::limit((string) ($response->json('error.message') ?: 'réessayez plus tard.'), 200));
        }

        return $response->json() ?? [];
    }
}
