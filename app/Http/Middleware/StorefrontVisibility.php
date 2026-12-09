<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Private storefront (Boutique en ligne › Privé): visitors see a « bientôt disponible » page, staff browse normally. */
class StorefrontVisibility
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Setting::get('storefront.visibility') !== 'private') {
            return $next($request);
        }

        $staff = auth('web')->user();
        if ($staff && $staff->is_active) {
            return $next($request);
        }

        return response()->view('site.private', [
            'store' => Setting::group('store'),
            'message' => (string) Setting::get('storefront.private_message'),
        ], 503)->header('Retry-After', '3600');
    }
}
