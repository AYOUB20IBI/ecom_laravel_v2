<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Integration;
use App\Support\Google\Google;
use App\Support\Google\GoogleException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/** « Se connecter avec Google » (popup): Google sign-in, then the refresh token is saved encrypted. */
class GoogleConnectController extends Controller
{
    public function connect(Request $request): RedirectResponse|View
    {
        Gate::authorize('settings');
        abort_unless(Google::supportsOAuth(), 404);

        $state = Str::random(40);
        $request->session()->put('google_connect', ['state' => $state, 'popup' => $request->boolean('popup')]);

        return redirect()->away(Google::authorizeUrl($state, route('admin.settings.google.callback')));
    }

    public function callback(Request $request): RedirectResponse|View
    {
        Gate::authorize('settings');
        $expected = $request->session()->pull('google_connect');
        $popup = (bool) ($expected['popup'] ?? false);

        if (! hash_equals((string) ($expected['state'] ?? ''), (string) $request->query('state', '')) || $expected === null) {
            return $this->finish('toast_error', 'La connexion a expiré, recommencez.', $popup);
        }
        if ($request->filled('error') || ! $request->filled('code')) {
            return $this->finish('toast_error', 'Connexion annulée sur Google.', $popup);
        }

        try {
            $connected = Google::exchangeCode((string) $request->query('code'), route('admin.settings.google.callback'));
        } catch (GoogleException $e) {
            return $this->finish('toast_error', $e->getMessage(), $popup);
        }

        $account = Integration::for('google');
        $account->fill([
            'credentials' => ['refresh_token' => $connected['refresh_token']],
            'account_name' => mb_substr($connected['email'], 0, 190),
            'connected_at' => now(),
            'user_id' => auth()->id(),
        ])->save();
        ActivityLog::record('integration.connected', $account, ['provider' => 'google']);

        return $this->finish('toast', 'Compte Google connecté', $popup);
    }

    private function finish(string $key, string $message, bool $popup): RedirectResponse|View
    {
        $url = route('admin.settings.google');
        if (! $popup) {
            return redirect($url)->with($key, $message);
        }
        session()->flash($key, $message); // shown when the settings page reloads

        return view('admin.payment-connected', ['provider' => 'google', 'url' => $url, 'message' => $message, 'failed' => $key === 'toast_error']);
    }
}
