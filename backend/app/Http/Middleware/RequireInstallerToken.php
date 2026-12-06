<?php

namespace App\Http\Middleware;

use App\Install\InstallerException;
use App\Install\InstallerToken;
use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request through only when it carries the installer token (header X-Install-Token).
 *
 * Wrong guesses are limited per IP address. The counter lives in the file cache because the
 * database may not exist yet while installing.
 */
class RequireInstallerToken
{
    private const MAX_ATTEMPTS = 10;

    private const DECAY_SECONDS = 60;

    public function __construct(private readonly InstallerToken $token) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->token->isConfigured()) {
            throw new InstallerException('token_missing', 503);
        }

        $limiter = new RateLimiter(Cache::store('file'));
        $key = 'installer-token:'.$request->ip();

        if ($limiter->tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw new InstallerException('too_many_attempts', 429);
        }

        if (! $this->token->matches((string) $request->header('X-Install-Token'))) {
            $limiter->hit($key, self::DECAY_SECONDS);

            throw new InstallerException('invalid_token', 403);
        }

        $limiter->clear($key);

        return $next($request);
    }
}
