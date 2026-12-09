<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rate limits Fortify endpoints that have no limiter of their own
 * (forgot / reset password, password confirmation, e-mail verification).
 */
class ThrottleSensitiveRequests
{
    private const PATHS = [
        'admin/forgot-password',
        'admin/reset-password',
        'admin/user/confirm-password',
        'admin/email/verification-notification',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('POST') && $request->is(...self::PATHS)) {
            $key = 'sensitive:'.$request->path().'|'.$request->ip();

            if (RateLimiter::tooManyAttempts($key, 5)) {
                abort(429, 'Trop de tentatives. Réessayez dans une minute.');
            }

            RateLimiter::hit($key, 60);
        }

        return $next($request);
    }
}
