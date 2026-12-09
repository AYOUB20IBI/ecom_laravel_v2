<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers on every web response.
 * Alpine/Livewire evaluate expressions at runtime, so scripts need 'unsafe-eval'.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = [
            'Content-Security-Policy' => self::policy(),
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];
        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        // Admin pages and account pages must never be cached by shared caches.
        if ($request->is('admin', 'admin/*')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        $response->headers->remove('X-Powered-By');

        return $response;
    }

    /**
     * The Content-Security-Policy. $formActions: other origins a form may be sent to (payment pages:
     * the gateways' hosted pages).
     *
     * @param  list<string>  $formActions
     */
    public static function policy(array $formActions = []): string
    {
        $vite = app()->environment('local') && is_file(public_path('hot'))
            ? ' '.trim((string) file_get_contents(public_path('hot')))
            : '';
        $viteWs = $vite !== '' ? ' '.str_replace(['http://', 'https://'], ['ws://', 'wss://'], trim($vite)) : '';

        $csp = implode('; ', [
            "default-src 'self'",
            // Google Analytics / Tag Manager (Paramètres › Google et SEO).
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://www.googletagmanager.com{$vite}",
            "style-src 'self' 'unsafe-inline' https://fonts.bunny.net{$vite}",
            "font-src 'self' data: https://fonts.bunny.net",
            "img-src 'self' data: blob: https:",
            "connect-src 'self' https://*.google-analytics.com https://*.analytics.google.com https://*.googletagmanager.com{$vite}{$viteWs}",
            "media-src 'self' https:",
            // Builder video / map widgets (same hosts as BuilderEmbedSanitizer).
            "frame-src 'self' https://www.youtube-nocookie.com https://www.youtube.com https://player.vimeo.com https://www.google.com https://www.googletagmanager.com",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'".($formActions ? ' '.implode(' ', $formActions) : ''),
            "frame-ancestors 'self'",
        ]);

        return $csp;
    }
}
