<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Browser security headers on every response. */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $h = $response->headers;
        $h->set('X-Frame-Options', 'DENY');                       // can't be shown inside another site (clickjacking)
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('Referrer-Policy', 'same-origin');
        $h->set('Permissions-Policy', 'geolocation=(), microphone=(), payment=(), usb=()');
        $h->set('Content-Security-Policy', "frame-ancestors 'none'; base-uri 'self'; object-src 'none'; form-action 'self'");
        $h->set('Cross-Origin-Opener-Policy', 'same-origin');
        if ($request->isSecure()) $h->set('Strict-Transport-Security', 'max-age=31536000');  // always use HTTPS
        if ($request->is('api/*') || $request->is('login') || $request->is('logout')) $h->set('Cache-Control', 'no-store, private');
        $h->remove('X-Powered-By');
        return $response;
    }
}
