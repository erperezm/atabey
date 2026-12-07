<?php

namespace App\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Turns common failures into JSON responses with a translated message.
 *
 * Laravel's own messages ("Unauthenticated.", "Server Error") are English only. Here each
 * failure maps to a key in lang/{locale}/errors.php, so the Angular app can show the
 * message as is. Validation errors are left to Laravel (422 with per-field messages).
 */
class ApiErrorResponder
{
    /** HTTP status => translation key. */
    private const MESSAGES = [
        401 => 'errors.unauthenticated',
        403 => 'errors.forbidden',
        404 => 'errors.not_found',
        405 => 'errors.method_not_allowed',
        419 => 'errors.csrf_mismatch',
        423 => 'errors.project_archived',
        426 => 'errors.https_required',
        429 => 'errors.too_many_requests',
    ];

    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*') && ! $request->expectsJson()) {
            return null;
        }

        $status = $this->statusFor($e);

        if ($status === null) {
            return null; // Validation and other cases keep Laravel's default response.
        }

        $key = self::MESSAGES[$status] ?? ($status >= 500 ? 'errors.server_error' : null);

        if ($key === null) {
            return null;
        }

        return response()->json(['message' => __($key)], $status, $this->headersFor($e));
    }

    private function statusFor(Throwable $e): ?int
    {
        return match (true) {
            $e instanceof ValidationException => null,
            $e instanceof AuthenticationException => 401,
            $e instanceof AuthorizationException => 403,
            $e instanceof TokenMismatchException => 419,
            $e instanceof HttpExceptionInterface => $e->getStatusCode(),
            // Unexpected failure: hide internals unless debugging locally.
            default => config('app.debug') ? null : 500,
        };
    }

    /**
     * @return array<string, string>
     */
    private function headersFor(Throwable $e): array
    {
        return $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];
    }
}
