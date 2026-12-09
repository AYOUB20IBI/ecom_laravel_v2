<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\PaymentProvider;
use App\Payments\Gateways\PayPal;
use App\Payments\Gateways\Stripe;
use App\Payments\PaymentException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * « Se connecter avec Stripe / PayPal »: sends the owner to the gateway, then saves the connected account.
 * Opened in a popup (?popup=1): the callback then closes it and tells the settings page to reload.
 */
class PaymentConnectController extends Controller
{
    public function connect(Request $request, string $provider): RedirectResponse|View
    {
        Gate::authorize('settings');
        $state = Str::random(40);
        $popup = $request->boolean('popup');
        $request->session()->put('payment_connect', ['provider' => $provider, 'state' => $state, 'popup' => $popup]);
        $callback = route('admin.settings.payments.callback', $provider);

        try {
            return match ($provider) {
                'stripe' => $this->ensure(app(Stripe::class)->supportsOAuth(), fn () => redirect()->away(Stripe::authorizeUrl($state, $callback))),
                'paypal' => $this->ensure(app(PayPal::class)->supportsOAuth(), fn () => redirect()->away(app(PayPal::class)->onboardingUrl($state, $callback.'?state='.$state))),
                default => abort(404),
            };
        } catch (PaymentException $e) {
            return $this->back($provider, $e->getMessage(), $popup);
        }
    }

    public function callback(Request $request, string $provider): RedirectResponse|View
    {
        Gate::authorize('settings');
        $expected = $request->session()->pull('payment_connect');
        $popup = (bool) ($expected['popup'] ?? false);
        if (($expected['provider'] ?? null) !== $provider || ! hash_equals((string) ($expected['state'] ?? ''), (string) $request->query('state', ''))) {
            return $this->back($provider, 'La connexion a expiré, recommencez.', $popup);
        }

        $method = PaymentProvider::for($provider);
        try {
            if ($provider === 'stripe') {
                if ($request->filled('error')) {
                    return $this->back($provider, 'Connexion annulée sur Stripe.', $popup);
                }
                $connected = app(Stripe::class)->exchangeCode((string) $request->query('code'));
                $method->fill(['credentials' => $connected['credentials'], 'mode' => $connected['mode']]);
            } else {
                $merchantId = (string) $request->query('merchantIdInPayPal', '');
                if ($request->query('permissionsGranted') !== 'true' || ! preg_match('/^[A-Z0-9]{8,20}$/', $merchantId)) {
                    return $this->back($provider, 'PayPal n\'a pas accordé l\'autorisation de paiement.', $popup);
                }
                $method->fill(['credentials' => ['merchant_id' => $merchantId], 'mode' => app(PayPal::class)->partnerMode()]);
            }

            $method->fill(['connection' => 'oauth', 'user_id' => auth()->id()]);
            $method->fill(['account_name' => mb_substr($method->gateway()->verify($method), 0, 190), 'verified_at' => now()])->save();
        } catch (PaymentException $e) {
            $method->fill(['verified_at' => null, 'is_active' => false]);
            if ($method->isDirty() && $method->exists) {
                $method->save();
            }

            return $this->back($provider, $e->getMessage(), $popup);
        }

        ActivityLog::record('payment_provider.connected', $method, ['provider' => $provider, 'mode' => $method->mode]);

        return $this->finish($provider, 'toast', $method->label().' connecté. Activez-le pour l\'utiliser.', $popup);
    }

    private function ensure(bool $available, callable $then): RedirectResponse
    {
        abort_unless($available, 404);

        return $then();
    }

    private function back(string $provider, string $message, bool $popup = false): RedirectResponse|View
    {
        return $this->finish($provider, 'toast_error', $message, $popup);
    }

    /** Back to the settings page, or, in the popup, a page that closes it and reloads the settings page. */
    private function finish(string $provider, string $key, string $message, bool $popup): RedirectResponse|View
    {
        $url = route('admin.settings.payments.edit', $provider);
        if (! $popup) {
            return redirect($url)->with($key, $message);
        }
        session()->flash($key, $message); // shown when the settings page reloads

        return view('admin.payment-connected', ['provider' => $provider, 'url' => $url, 'message' => $message, 'failed' => $key === 'toast_error']);
    }
}
