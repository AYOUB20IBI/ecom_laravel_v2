<?php

namespace App\Http\Controllers\Site;

use App\Actions\Payments\RecordPayment;
use App\Enums\FinancialStatus;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SecurityHeaders;
use App\Models\Order;
use App\Models\PaymentProvider;
use App\Payments\Gateways\Payzone;
use App\Payments\PaymentException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

/**
 * Online payment of an order: the page « Payer ma commande » (signed link sent to the customer, and
 * later the checkout), the return from the gateway and the gateways' notifications (webhooks).
 */
class PaymentController extends Controller
{
    /** Days a payment link stays valid. */
    public const LINK_DAYS = 30;

    public static function link(Order $order): string
    {
        return URL::temporarySignedRoute('payments.show', now()->addDays(self::LINK_DAYS), ['order' => $order->number]);
    }

    public function show(Order $order): Response
    {
        return response()->view('site.payment', [
            'order' => $order,
            'providers' => $this->payable($order) ? PaymentProvider::query()->activeOnline()->get() : collect(),
            'status' => $order->isCancelled() ? 'cancelled' : ($order->financial_status === FinancialStatus::Pending ? 'pending' : 'paid'),
            'startUrl' => fn (string $provider) => URL::temporarySignedRoute('payments.start', now()->addHours(2), ['order' => $order->number, 'provider' => $provider]),
        ])->header('Content-Security-Policy', SecurityHeaders::policy($this->gatewayOrigins()));
    }

    public function start(Order $order, string $provider): Response|RedirectResponse
    {
        $method = PaymentProvider::query()->activeOnline()->where('provider', $provider)->first();
        if (! $method || ! $this->payable($order)) {
            return redirect()->to(self::link($order))->with('payment_error', 'Ce moyen de paiement n\'est pas disponible pour cette commande.');
        }

        try {
            $redirect = $method->gateway()->start(
                $method,
                $order,
                URL::temporarySignedRoute('payments.return', now()->addDay(), ['order' => $order->number, 'provider' => $provider]),
                self::link($order),
            );
        } catch (PaymentException $e) {
            Log::warning('Paiement '.$provider.' impossible pour '.$order->name().' : '.$e->getMessage());

            return redirect()->to(self::link($order))->with('payment_error', 'Le paiement n\'a pas pu démarrer. Réessayez ou choisissez un autre moyen de paiement.');
        }

        if ($redirect->method === 'POST') {
            return response()->view('site.payment-redirect', ['redirect' => $redirect])
                ->header('Content-Security-Policy', SecurityHeaders::policy($this->gatewayOrigins()));
        }

        return redirect()->away($redirect->url);
    }

    /** Back from the gateway. The link is signed by us; the gateways add their own parameters. */
    public function return(Request $request, Order $order, string $provider, RecordPayment $record): RedirectResponse
    {
        if (! $request->hasValidSignatureWhileIgnoring(array_values(array_diff(array_keys($request->query()), ['expires', 'signature'])))) {
            abort(403);
        }

        $method = PaymentProvider::query()->where('provider', $provider)->where('provider', '!=', 'cod')->first();
        if ($method?->isConnected() && $order->financial_status === FinancialStatus::Pending) {
            try {
                $result = $method->gateway()->confirmReturn($method, $order, $request);
                if ($result && $result->orderId === $order->id) {
                    $record->handle($method, $result);
                }
            } catch (PaymentException $e) {
                Log::warning('Retour '.$provider.' pour '.$order->name().' : '.$e->getMessage());
            }
        }

        return redirect()->to(self::link($order))->with('payment_returned', true);
    }

    public function webhook(Request $request, string $provider, RecordPayment $record): Response|JsonResponse
    {
        $method = PaymentProvider::query()->where('provider', $provider)->where('provider', '!=', 'cod')->first();
        if (! $method?->isConnected()) {
            return response('Moyen de paiement non configuré.', 404);
        }

        try {
            $result = $method->gateway()->webhook($method, $request);
            if ($result) {
                $record->handle($method, $result);
            }
        } catch (PaymentException $e) {
            Log::warning('Webhook '.$provider.' refusé : '.$e->getMessage());

            return response('Signature invalide.', 400);
        }

        return $provider === 'payzone'
            ? response()->json(['status' => 'OK', 'message' => 'Status recorded'])
            : response('ok');
    }

    /**
     * Hosted payment pages a form of ours may lead to (CSP form-action also covers the redirects).
     *
     * @return list<string>
     */
    private function gatewayOrigins(): array
    {
        $origins = [];
        foreach (PaymentProvider::query()->activeOnline()->get() as $method) {
            $origins = [...$origins, ...match ($method->provider) {
                'stripe' => ['https://checkout.stripe.com'],
                'paypal' => ['https://www.paypal.com', 'https://www.sandbox.paypal.com'],
                'payzone' => [self::origin((new Payzone)->paywallUrl($method))],
                default => [],
            }];
        }

        return array_values(array_unique(array_filter($origins)));
    }

    private static function origin(string $url): ?string
    {
        $parts = parse_url($url);

        return ($parts['scheme'] ?? '') === 'https' && ! empty($parts['host']) && preg_match('/^[a-z0-9.-]+$/i', $parts['host'])
            ? 'https://'.$parts['host'] : null;
    }

    private function payable(Order $order): bool
    {
        return $order->financial_status === FinancialStatus::Pending && ! $order->isCancelled() && $order->total > 0;
    }
}
