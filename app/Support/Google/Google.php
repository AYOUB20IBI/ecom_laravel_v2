<?php

namespace App\Support\Google;

use App\Models\Integration;
use App\Models\Setting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Google account of the store (« Se connecter avec Google »): Search Console (site verification +
 * sitemap) and Google Analytics (choice of the measurement ID). Plain HTTP calls, no SDK.
 * The one-click login needs an OAuth client of the store (GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET).
 */
class Google
{
    public const AUTHORIZE_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public const SCOPES = [
        'openid',
        'email',
        'https://www.googleapis.com/auth/siteverification',
        'https://www.googleapis.com/auth/webmasters',
        'https://www.googleapis.com/auth/analytics.readonly',
    ];

    public static function supportsOAuth(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public static function authorizeUrl(string $state, string $redirectUri): string
    {
        return self::AUTHORIZE_URL.'?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => implode(' ', self::SCOPES),
            'access_type' => 'offline', // refresh token
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
        ]);
    }

    /** @return array{refresh_token: string, email: string} */
    public static function exchangeCode(string $code, string $redirectUri): array
    {
        $response = self::send(fn () => Http::asForm()->timeout(20)->post(self::TOKEN_URL, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'redirect_uri' => $redirectUri,
        ]), 'Google a refusé la connexion. Recommencez.');

        $refresh = (string) $response->json('refresh_token');
        $access = (string) $response->json('access_token');
        if ($refresh === '' || $access === '') {
            throw new GoogleException('Google n\'a pas donné l\'accès hors connexion. Recommencez.');
        }

        $email = (string) self::send(fn () => Http::withToken($access)->timeout(20)
            ->get('https://openidconnect.googleapis.com/v1/userinfo'), 'Compte Google introuvable.')->json('email');

        return ['refresh_token' => $refresh, 'email' => $email];
    }

    /** Store URL as Search Console knows it (URL-prefix property, with the trailing slash). */
    public static function siteUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/';
    }

    /**
     * Gets the verification tag, puts it on the store, asks Google to check it, then adds the site to
     * Search Console and sends the sitemap.
     */
    public static function verifySite(Integration $google): void
    {
        $site = ['type' => 'SITE', 'identifier' => self::siteUrl()];

        $tag = (string) self::api($google)->post('https://www.googleapis.com/siteVerification/v1/token', [
            'site' => $site, 'verificationMethod' => 'META',
        ])->throwIf(fn (Response $r) => $r->failed())->json('token');
        $code = self::verificationCode($tag);
        if ($code === null) {
            throw new GoogleException('Google n\'a pas donné de code de validation.');
        }
        Setting::put('google', [...Setting::group('google'), 'verification' => $code]);

        $verified = self::api($google)->post('https://www.googleapis.com/siteVerification/v1/webResource?verificationMethod=META', ['site' => $site]);
        if ($verified->failed()) {
            throw new GoogleException('Google n\'a pas pu lire la boutique à '.self::siteUrl().' : elle doit être en ligne et publique. Le code de validation est enregistré, réessayez une fois la boutique en ligne.');
        }

        $encoded = rawurlencode(self::siteUrl());
        self::api($google)->put("https://www.googleapis.com/webmasters/v3/sites/{$encoded}")->throwIf(fn (Response $r) => $r->failed());
        self::api($google)->put("https://www.googleapis.com/webmasters/v3/sites/{$encoded}/sitemaps/".rawurlencode(route('seo.sitemap')))
            ->throwIf(fn (Response $r) => $r->failed());
    }

    /**
     * The account's web streams, for the Analytics choice.
     *
     * @return array<string, string> measurement ID => « Propriété · Flux »
     */
    public static function webStreams(Integration $google): array
    {
        $summaries = self::api($google)->get('https://analyticsadmin.googleapis.com/v1beta/accountSummaries', ['pageSize' => 50])
            ->throwIf(fn (Response $r) => $r->failed())->json('accountSummaries') ?? [];

        $streams = [];
        $properties = collect($summaries)->flatMap(fn ($a) => $a['propertySummaries'] ?? [])->take(25);
        foreach ($properties as $property) {
            $items = self::api($google)->get('https://analyticsadmin.googleapis.com/v1beta/'.$property['property'].'/dataStreams')
                ->throwIf(fn (Response $r) => $r->failed())->json('dataStreams') ?? [];
            foreach ($items as $stream) {
                $id = $stream['webStreamData']['measurementId'] ?? null;
                if (is_string($id) && preg_match('/^G-[A-Z0-9]{4,15}$/', $id)) {
                    $streams[$id] = ($property['displayName'] ?? 'Propriété').' · '.($stream['displayName'] ?? $id).' ('.$id.')';
                }
            }
        }

        return $streams;
    }

    /** `<meta name="google-site-verification" content="abc">` or `abc` → `abc`. */
    public static function verificationCode(?string $value): ?string
    {
        $value = trim((string) $value);
        if (preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $value, $m)) {
            $value = trim($m[1]);
        }

        return preg_match('/^[A-Za-z0-9_-]{10,100}$/', $value) ? $value : null;
    }

    /** Authenticated client; the access token is refreshed and cached for its lifetime. */
    private static function api(Integration $google): PendingRequest
    {
        $refresh = (string) $google->credential('refresh_token');
        if ($refresh === '') {
            throw new GoogleException('Connectez d\'abord votre compte Google.');
        }

        $token = Cache::get($key = 'google-token:'.hash('sha256', $refresh));
        if (! $token) {
            $response = self::send(fn () => Http::asForm()->timeout(20)->post(self::TOKEN_URL, [
                'grant_type' => 'refresh_token',
                'refresh_token' => $refresh,
                'client_id' => config('services.google.client_id'),
                'client_secret' => config('services.google.client_secret'),
            ]), 'L\'accès à Google a expiré : reconnectez votre compte.');
            $token = (string) $response->json('access_token');
            Cache::put($key, $token, max(60, (int) $response->json('expires_in', 3600) - 60));
        }

        return Http::withToken($token)->acceptJson()->timeout(20);
    }

    private static function send(callable $call, string $message): Response
    {
        try {
            $response = $call();
        } catch (Throwable) {
            throw new GoogleException('Google ne répond pas. Réessayez.');
        }
        if ($response->failed()) {
            throw new GoogleException($message);
        }

        return $response;
    }
}
