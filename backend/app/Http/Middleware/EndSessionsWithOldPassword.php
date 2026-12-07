<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Session\Middleware\AuthenticateSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends the sessions that were opened with a password the user has since changed (ATB-1.3).
 *
 * It is Laravel's `AuthenticateSession` pinned to the `web` guard: that guard owns the cookie
 * session, while `auth:sanctum` (which runs after this) only reads it. Pinning it also keeps
 * the answer the same however many requests the same process has already served.
 */
class EndSessionsWithOldPassword extends AuthenticateSession
{
    public function handle($request, Closure $next): Response
    {
        $this->auth->shouldUse('web');

        return parent::handle($request, $next);
    }
}
