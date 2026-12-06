<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the application locale from the Accept-Language header so that API
 * messages come back in the language the user is working in.
 *
 * Only languages listed in config('atabey.locales') are accepted; anything
 * else falls back to the first one (English).
 */
class SetLocaleFromRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var list<string> $supported */
        $supported = config('atabey.locales');

        App::setLocale($request->getPreferredLanguage($supported) ?? $supported[0]);

        return $next($request);
    }
}
