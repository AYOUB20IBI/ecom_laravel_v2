<?php

namespace App\Payments\Gateways;

use App\Models\Order;
use App\Models\PaymentProvider;
use App\Models\Setting;
use App\Payments\Gateway;
use App\Payments\Gateways;
use App\Payments\PaymentException;
use App\Payments\PaymentRedirect;
use App\Payments\PaymentResult;
use App\Support\Money;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * PayPal Checkout (Orders v2) through the REST API. Manual: the store's own REST app (client ID +
 * secret). « Se connecter avec PayPal »: partner onboarding when PAYPAL_PARTNER_* are in .env; the
 * store's account is then used through the partner keys and a PayPal-Auth-Assertion.
 * PayPal does not take dirhams: totals are converted with the rate set in the settings.
 */
class PayPal implements Gateway
{
    /** Currencies offered for the conversion (2 decimals). */
    public const CURRENCIES = ['EUR' => 'Euro (EUR)', 'USD' => 'Dollar US (USD)', 'GBP' => 'Livre sterling (GBP)', 'CAD' => 'Dollar canadien (CAD)'];

    /** Currencies PayPal accepts directly, among the ones a store may use. */
    private const SUPPORTED = ['EUR', 'USD', 'GBP', 'CAD', 'AUD', 'CHF', 'SEK', 'NOK', 'DKK', 'PLN', 'CZK', 'NZD', 'SGD', 'HKD', 'MXN', 'BRL'];

    public function credentialFields(): array
    {
        return [
            'client_id' => ['Client ID', false, 'developer.paypal.com › Apps & Credentials › votre application REST.'],
            'client_secret' => ['Secret', true, 'Le « Secret » de la même application.'],
            'webhook_id' => ['ID du webhook', false, 'Créez un webhook « PAYMENT.CAPTURE.COMPLETED » à l\'adresse indiquée ci-dessous, puis copiez son ID.'],
        ];
    }

    public function supportsOAuth(): bool
    {
        return filled(config('services.paypal.partner_client_id')) && filled(config('services.paypal.partner_secret'))
            && filled(config('services.paypal.partner_merchant_id'));
    }

    public static function baseUrl(string $mode): string
    {
        return $mode === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
    }

    /** Partner onboarding link: the merchant signs in to PayPal and grants the payments permission. */
    public function onboardingUrl(string $trackingId, string $returnUrl): string
    {
        $mode = $this->partnerMode();
        $response = $this->partnerClient($mode)->post(self::baseUrl($mode).'/v2/customer/partner-referrals', [
            'tracking_id' => $trackingId,
            'operations' => [[
                'operation' => 'API_INTEGRATION',
                'api_integration_preference' => ['rest_api_integration' => [
                    'integration_method' => 'PAYPAL',
                    'integration_type' => 'THIRD_PARTY',
                    'third_party_details' => ['features' => ['PAYMENT', 'REFUND']],
                ]],
            ]],
            'products' => ['EXPRESS_CHECKOUT'],
            'legal_consents' => [['type' => 'SHARE_DATA_CONSENT', 'granted' => true]],
            'partner_config_override' => ['return_url' => $returnUrl],
        ]);
        $link = collect($response->json('links') ?? [])->firstWhere('rel', 'action_url')['href'] ?? null;
        if ($response->failed() || ! $link) {
            throw new PaymentException('PayPal n\'a pas pu préparer la connexion. Vérifiez les clés partenaire.');
        }

        return $link;
    }

    public function partnerMode(): string
    {
        return config('services.paypal.partner_mode') === 'live' ? 'live' : 'test';
    }

    public function verify(PaymentProvider $provider): string
    {
        if ($provider->connection === 'oauth') {
            $merchant = (string) $provider->credential('merchant_id');
            $mode = $this->partnerMode();
            $status = $this->call($this->partnerClient($mode)->get(self::baseUrl($mode).'/v1/customer/partners/'
                .config('services.paypal.partner_merchant_id').'/merchant-integrations/'.rawurlencode($merchant)));
            if (empty($status['payments_receivable'])) {
                throw new PaymentException('Votre compte PayPal ne peut pas encore recevoir de paiements (confirmez votre e-mail PayPal).');
            }

            return (string) ($status['primary_email'] ?? 'Compte PayPal '.$merchant);
        }

        if (! $provider->credential('client_id') || ! $provider->credential('client_secret')) {
            throw new PaymentException('Saisissez le Client ID et le Secret.');
        }
        Cache::forget($this->tokenKey($provider));
        $this->token($provider);

        return 'Application PayPal …'.Str::substr((string) $provider->credential('client_id'), -6);
    }

    /** Currency and converted amount of an order. @return array{0: string, 1: int} */
    public static function amount(PaymentProvider $provider, Order $order): array
    {
        $store = Gateways::storeCurrency();
        if (in_array($store, self::SUPPORTED, true)) {
            return [$store, $order->total];
        }
        $currency = (string) $provider->setting('currency', 'EUR');
        $rate = (string) $provider->setting('rate', '');
        if (! array_key_exists($currency, self::CURRENCIES) || $rate === '') {
            throw new PaymentException('PayPal n\'accepte pas le '.$store.' : indiquez la devise et le taux de conversion dans Paramètres › Paiements › PayPal.');
        }

        return [$currency, Gateways::convert($order->total, $rate)];
    }

    public function start(PaymentProvider $provider, Order $order, string $returnUrl, string $cancelUrl): PaymentRedirect
    {
        [$currency, $amount] = self::amount($provider, $order);
        $paypalOrder = $this->call($this->client($provider)->withHeaders(['PayPal-Request-Id' => 'order-'.$order->id.'-'.Str::random(8)])
            ->post($this->base($provider).'/v2/checkout/orders', [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => (string) $order->number,
                    'custom_id' => (string) $order->id,
                    'description' => 'Commande '.$order->name(),
                    'amount' => ['currency_code' => $currency, 'value' => Gateways::decimal($amount)],
                ]],
                'payment_source' => ['paypal' => ['experience_context' => [
                    'brand_name' => Str::limit((string) (Setting::get('store.name') ?: config('app.name')), 120, ''),
                    'user_action' => 'PAY_NOW',
                    'shipping_preference' => 'NO_SHIPPING',
                    'return_url' => $returnUrl,
                    'cancel_url' => $cancelUrl,
                ]]],
            ]));

        $link = collect($paypalOrder['links'] ?? [])->first(fn ($l) => in_array($l['rel'] ?? '', ['payer-action', 'approve'], true))['href'] ?? null;
        if (! $link) {
            throw new PaymentException('PayPal n\'a pas renvoyé de page de paiement.');
        }

        return new PaymentRedirect($link);
    }

    public function confirmReturn(PaymentProvider $provider, Order $order, Request $request): ?PaymentResult
    {
        $token = (string) $request->query('token', '');
        if (! preg_match('/^[A-Z0-9]{10,40}$/', $token)) {
            return null;
        }

        $response = $this->client($provider)->withHeaders(['PayPal-Request-Id' => 'capture-'.$token])
            ->withBody('{}', 'application/json')->post($this->base($provider).'/v2/checkout/orders/'.$token.'/capture');
        // Already captured (page reloaded): read the order instead.
        if ($response->status() === 422 && $response->json('details.0.issue') === 'ORDER_ALREADY_CAPTURED') {
            $response = $this->client($provider)->get($this->base($provider).'/v2/checkout/orders/'.$token);
        }

        return $this->orderResult($this->call($response));
    }

    public function webhook(PaymentProvider $provider, Request $request): ?PaymentResult
    {
        $event = json_decode($request->getContent(), true) ?: [];
        $webhookId = (string) ($provider->connection === 'oauth' ? config('services.paypal.partner_webhook_id') : $provider->credential('webhook_id'));
        if ($webhookId === '' || ! $this->validWebhook($provider, $request, $event, $webhookId)) {
            throw new PaymentException('Notification PayPal non authentique.');
        }
        if (($event['event_type'] ?? '') !== 'PAYMENT.CAPTURE.COMPLETED') {
            return null;
        }

        $capture = $event['resource'] ?? [];
        $orderId = (int) ($capture['custom_id'] ?? 0);
        $paypalOrderId = (string) ($capture['supplementary_data']['related_ids']['order_id'] ?? '');
        if (! $orderId || $paypalOrderId === '') {
            return null;
        }

        return new PaymentResult(
            orderId: $orderId,
            reference: $paypalOrderId,
            paid: ($capture['status'] ?? '') === 'COMPLETED',
            amount: isset($capture['amount']['value']) ? Money::toCents((string) $capture['amount']['value']) : null,
            currency: (string) ($capture['amount']['currency_code'] ?? ''),
            data: ['capture_id' => $capture['id'] ?? null],
        );
    }

    /** PayPal checks the notification itself (headers + webhook ID). */
    private function validWebhook(PaymentProvider $provider, Request $request, array $event, string $webhookId): bool
    {
        $headers = [];
        foreach (['auth_algo' => 'PAYPAL-AUTH-ALGO', 'cert_url' => 'PAYPAL-CERT-URL', 'transmission_id' => 'PAYPAL-TRANSMISSION-ID',
            'transmission_sig' => 'PAYPAL-TRANSMISSION-SIG', 'transmission_time' => 'PAYPAL-TRANSMISSION-TIME'] as $key => $header) {
            $headers[$key] = (string) $request->header($header);
            if ($headers[$key] === '') {
                return false;
            }
        }

        $response = $this->client($provider)->post($this->base($provider).'/v1/notifications/verify-webhook-signature', [
            ...$headers, 'webhook_id' => $webhookId, 'webhook_event' => $event,
        ]);

        return $response->successful() && $response->json('verification_status') === 'SUCCESS';
    }

    private function orderResult(array $paypalOrder): ?PaymentResult
    {
        $unit = $paypalOrder['purchase_units'][0] ?? [];
        $capture = $unit['payments']['captures'][0] ?? null;
        $orderId = (int) ($unit['custom_id'] ?? $capture['custom_id'] ?? 0);
        if (! $orderId || empty($paypalOrder['id'])) {
            return null;
        }

        return new PaymentResult(
            orderId: $orderId,
            reference: (string) $paypalOrder['id'],
            paid: ($paypalOrder['status'] ?? '') === 'COMPLETED' && ($capture['status'] ?? '') === 'COMPLETED',
            amount: isset($capture['amount']['value']) ? Money::toCents((string) $capture['amount']['value']) : null,
            currency: (string) ($capture['amount']['currency_code'] ?? ''),
            data: ['capture_id' => $capture['id'] ?? null],
        );
    }

    private function base(PaymentProvider $provider): string
    {
        return self::baseUrl($provider->connection === 'oauth' ? $this->partnerMode() : $provider->mode);
    }

    private function client(PaymentProvider $provider): PendingRequest
    {
        if ($provider->connection === 'oauth') {
            // Acting for the connected merchant: unsigned JWT naming the partner and the merchant.
            $encode = fn (array $data) => rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '=');
            $assertion = $encode(['alg' => 'none']).'.'.$encode(['iss' => config('services.paypal.partner_client_id'), 'payer_id' => $provider->credential('merchant_id')]).'.';

            return $this->partnerClient($this->partnerMode())->withHeaders(['PayPal-Auth-Assertion' => $assertion]);
        }

        return Http::withToken($this->token($provider))->acceptJson()->asJson()->timeout(20);
    }

    private function partnerClient(string $mode): PendingRequest
    {
        $token = Cache::remember('paypal:partner-token:'.$mode, now()->addMinutes(30), fn () => $this->fetchToken(
            $mode, (string) config('services.paypal.partner_client_id'), (string) config('services.paypal.partner_secret'),
        ));

        return Http::withToken($token)->acceptJson()->asJson()->timeout(20);
    }

    private function tokenKey(PaymentProvider $provider): string
    {
        return 'paypal:token:'.$provider->mode.':'.hash('sha256', (string) $provider->credential('client_id'));
    }

    private function token(PaymentProvider $provider): string
    {
        return Cache::remember($this->tokenKey($provider), now()->addMinutes(30), fn () => $this->fetchToken(
            $provider->mode, (string) $provider->credential('client_id'), (string) $provider->credential('client_secret'),
        ));
    }

    private function fetchToken(string $mode, string $clientId, string $secret): string
    {
        $response = Http::asForm()->withBasicAuth($clientId, $secret)->acceptJson()->timeout(20)
            ->post(self::baseUrl($mode).'/v1/oauth2/token', ['grant_type' => 'client_credentials']);
        if ($response->failed() || ! $response->json('access_token')) {
            throw new PaymentException($response->status() === 401
                ? 'PayPal a refusé le Client ID ou le Secret (vérifiez aussi le mode test / réel).'
                : 'PayPal ne répond pas, réessayez plus tard.');
        }

        return (string) $response->json('access_token');
    }

    /** @return array<string, mixed> */
    private function call(Response $response): array
    {
        if ($response->failed()) {
            throw new PaymentException('Erreur PayPal : '.Str::limit((string) ($response->json('details.0.description') ?: $response->json('message') ?: 'réessayez plus tard.'), 200));
        }

        return $response->json() ?? [];
    }
}
