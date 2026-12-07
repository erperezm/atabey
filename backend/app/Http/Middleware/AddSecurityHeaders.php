<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds browser-hardening headers to every response Laravel sends (ATB-0.13).
 *
 * The Angular files are served by Apache and get the same headers from the public `.htaccess`.
 * The API only returns JSON, so it can use the strictest Content-Security-Policy.
 */
class AddSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->add([
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
        ]);

        // HSTS only makes sense (and is only honoured) on a secure response.
        if ($request->isSecure()) {
            $response->headers->set(
                'Strict-Transport-Security',
                'max-age='.(int) config('atabey.security.hsts_max_age'),
            );
        }

        return $response;
    }
}
