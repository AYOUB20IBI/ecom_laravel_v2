<?php

namespace App\Livewire\Admin\Settings;

use App\Models\ActivityLog;
use App\Models\Integration;
use App\Models\Setting;
use App\Support\Google\Google as GoogleApi;
use App\Support\Google\GoogleException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Paramètres › Google et SEO: « Se connecter avec Google » (popup), Search Console (verification tag,
 * sitemap), Google Analytics 4, Tag Manager and the Google Shopping feed for Merchant Center.
 */
#[Title('Paramètres — Google, SEO et IA')]
class Google extends Component
{
    public string $verification = '';

    public string $gaId = '';

    public string $gtmId = '';

    public bool $trackEcommerce = true;

    public string $merchantId = '';

    // Intelligence artificielle: /llms.txt and the AI training crawlers in robots.txt.
    public bool $llmsEnabled = true;

    public string $llmsSummary = '';

    public bool $blockAiTraining = false;

    /** @var array<string, string> Analytics web streams of the connected account (measurement ID => label) */
    public array $streams = [];

    public ?string $googleError = null;

    public function mount(): void
    {
        $this->authorize('settings');

        $google = Setting::group('google');
        if (($google['feed_key'] ?? '') === '') {
            Setting::put('google', $google = [...$google, 'feed_key' => Str::random(32)]);
        }
        $this->verification = (string) $google['verification'];
        $this->gaId = (string) $google['ga_id'];
        $this->gtmId = (string) $google['gtm_id'];
        $this->trackEcommerce = (bool) $google['track_ecommerce'];
        $this->merchantId = (string) $google['merchant_id'];
        $this->llmsEnabled = (bool) $google['llms_enabled'];
        $this->llmsSummary = (string) $google['llms_summary'];
        $this->blockAiTraining = (bool) $google['block_ai_training'];
    }

    #[Computed]
    public function account(): Integration
    {
        return Integration::for('google');
    }

    protected function rules(): array
    {
        return [
            'verification' => ['nullable', 'string', 'max:500'],
            'gaId' => ['nullable', 'string', 'regex:/^G-[A-Z0-9]{4,15}$/'],
            'gtmId' => ['nullable', 'string', 'regex:/^GTM-[A-Z0-9]{4,12}$/'],
            'trackEcommerce' => ['boolean'],
            'merchantId' => ['nullable', 'string', 'regex:/^\d{5,20}$/'],
            'llmsEnabled' => ['boolean'],
            'llmsSummary' => ['nullable', 'string', 'max:1000'],
            'blockAiTraining' => ['boolean'],
        ];
    }

    protected function messages(): array
    {
        return [
            'gaId.regex' => 'Un ID de mesure commence par G-, par ex. G-AB12CD34EF.',
            'gtmId.regex' => 'Un ID de conteneur commence par GTM-, par ex. GTM-AB12CD3.',
            'merchantId.regex' => 'Uniquement des chiffres.',
        ];
    }

    public function save(): void
    {
        $this->authorize('settings');
        $this->gaId = strtoupper(trim($this->gaId));
        $this->gtmId = strtoupper(trim($this->gtmId));
        $this->merchantId = trim($this->merchantId);
        $this->validate();

        $code = trim($this->verification) === '' ? '' : GoogleApi::verificationCode($this->verification);
        if ($code === null) {
            $this->addError('verification', 'Collez la balise HTML donnée par Search Console, ou seulement son code (content).');

            return;
        }
        $this->verification = $code;

        $current = Setting::group('google');
        $value = [...$current,
            'verification' => $code,
            'site_verified_at' => $code === $current['verification'] ? $current['site_verified_at'] : null,
            'ga_id' => $this->gaId,
            'gtm_id' => $this->gtmId,
            'track_ecommerce' => $this->trackEcommerce,
            'merchant_id' => $this->merchantId,
            'llms_enabled' => $this->llmsEnabled,
            'llms_summary' => trim(strip_tags($this->llmsSummary)),
            'block_ai_training' => $this->blockAiTraining,
        ];
        Setting::put('google', $value);
        ActivityLog::record('settings.google_updated', null, ['ga_id' => $this->gaId, 'gtm_id' => $this->gtmId, 'merchant_id' => $this->merchantId, 'verification' => $code !== '', 'llms' => $this->llmsEnabled, 'block_ai_training' => $this->blockAiTraining]);

        $this->dispatch('toast', message: 'Google et SEO enregistrés');
    }

    /** One click: verification tag + Search Console property + sitemap. */
    public function verifySite(): void
    {
        $this->authorize('settings');
        $this->googleError = null;
        if (! $this->throttle()) {
            return;
        }

        try {
            GoogleApi::verifySite($this->account);
            Setting::put('google', [...Setting::group('google'), 'site_verified_at' => now()->toIso8601String()]);
            ActivityLog::record('settings.google_site_verified', null, ['site' => GoogleApi::siteUrl()]);
            $this->dispatch('toast', message: 'Site validé et sitemap envoyé à Google');
        } catch (GoogleException|RequestException|ConnectionException $e) {
            $this->googleError = $this->message($e);
        }
        $this->verification = (string) Setting::get('google.verification');
    }

    /** Lists the Analytics web streams of the account, to pick the measurement ID. */
    public function loadStreams(): void
    {
        $this->authorize('settings');
        $this->googleError = null;
        if (! $this->throttle()) {
            return;
        }

        try {
            $this->streams = GoogleApi::webStreams($this->account);
            if ($this->streams === []) {
                $this->googleError = 'Aucun flux Web Google Analytics dans ce compte. Créez une propriété GA4 avec un flux « Web ».';
            } elseif (count($this->streams) === 1) {
                $this->gaId = array_key_first($this->streams);
            }
        } catch (GoogleException|RequestException|ConnectionException $e) {
            $this->googleError = $this->message($e);
        }
    }

    public function chooseStream(string $id): void
    {
        $this->authorize('settings');
        if (array_key_exists($id, $this->streams)) {
            $this->gaId = $id;
        }
    }

    public function disconnect(): void
    {
        $this->authorize('settings');
        $account = $this->account;
        if ($account->exists) {
            $account->update(['credentials' => null, 'connected_at' => null, 'account_name' => null]);
        }
        ActivityLog::record('integration.disconnected', $account->exists ? $account : null, ['provider' => 'google']);
        $this->streams = [];
        unset($this->account);
        $this->dispatch('toast', message: 'Compte Google déconnecté');
    }

    /** A new secret feed URL (the old one stops working). */
    public function regenerateFeedKey(): void
    {
        $this->authorize('settings');
        Setting::put('google', [...Setting::group('google'), 'feed_key' => Str::random(32)]);
        ActivityLog::record('settings.google_feed_key_changed', null, []);
        $this->dispatch('toast', message: 'Nouvelle URL du flux créée. Mettez-la à jour dans Merchant Center.');
    }

    private function throttle(): bool
    {
        $key = 'google-api:'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->googleError = 'Trop d\'essais. Réessayez dans une minute.';

            return false;
        }
        RateLimiter::hit($key, 60);

        return true;
    }

    private function message(\Throwable $e): string
    {
        if ($e instanceof GoogleException) {
            return $e->getMessage();
        }
        if ($e instanceof RequestException && $e->response->status() === 403) {
            return 'Google a refusé l\'accès : reconnectez votre compte et acceptez toutes les autorisations, ou activez l\'API concernée dans Google Cloud.';
        }

        return 'Google ne répond pas. Réessayez.';
    }

    public function render(): View
    {
        $google = Setting::group('google');

        return view('livewire.admin.settings.google', [
            'google' => $google,
            'oauth' => GoogleApi::supportsOAuth(),
            'loginUrl' => GoogleApi::supportsOAuth()
                ? route('admin.settings.google.connect', ['popup' => 1])
                : 'https://search.google.com/search-console/welcome',
            'siteUrl' => GoogleApi::siteUrl(),
            'sitemapUrl' => route('seo.sitemap'),
            'llmsUrl' => route('seo.llms'),
            'feedUrl' => route('seo.google-feed', ['cle' => $google['feed_key']]),
            'redirectUri' => route('admin.settings.google.callback'),
            'isPrivate' => Setting::get('storefront.visibility') === 'private',
        ]);
    }
}
