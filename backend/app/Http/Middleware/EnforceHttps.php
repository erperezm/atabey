<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses plain HTTP when `atabey.security.force_https` is on (ATB-0.13).
 *
 * Page loads (GET/HEAD) are redirected to the https:// address. Anything else is rejected with
 * 426 instead of being redirected: by then the browser has already sent the body, and with it
 * a password or a token, over an unencrypted connection.
 */
class EnforceHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('atabey.security.force_https') || $request->isSecure()) {
            return $next($request);
        }

        if ($request->isMethodSafe()) {
            return redirect()->secure($request->getRequestUri(), 301);
        }

        abort(426);
    }
}
