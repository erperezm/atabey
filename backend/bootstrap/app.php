<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\AuthenticateAgent;
use App\Http\Middleware\EndSessionsWithOldPassword;
use App\Http\Middleware\EnforceHttps;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsureProjectManager;
use App\Http\Middleware\EnsureProjectMember;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SetLocaleFromRequest;
use App\Support\ApiErrorResponder;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // The installer must not depend on sessions or the database (see routes/install.php).
            Route::prefix('api/install')->group(base_path('routes/install.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum SPA mode: cookie session + CSRF for requests from the Angular app.
        $middleware->statefulApi();
        // Global (not just the api group) so that 404s for unknown URLs are translated too.
        $middleware->append(SetLocaleFromRequest::class);
        // Production hardening (ATB-0.13): HTTPS first, then headers on whatever response comes back.
        $middleware->prepend(EnforceHttps::class);
        $middleware->append(AddSecurityHeaders::class);
        // Per-user request limit for the whole API; the limiter itself is defined in AppServiceProvider.
        $middleware->throttleApi();
        $middleware->alias([
            'agent.token' => AuthenticateAgent::class,
            'project.member' => EnsureProjectMember::class,
            'platform.admin' => EnsurePlatformAdmin::class,
            'project.manager' => EnsureProjectManager::class,
            'session.password' => EndSessionsWithOldPassword::class,
            'user.active' => EnsureUserIsActive::class,
        ]);
        // Check membership BEFORE route model binding, so a project the user cannot enter answers
        // 403 whether it exists or not (binding would answer 404 and reveal which ids exist).
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureProjectMember::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureProjectManager::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(
            fn (Throwable $e, Request $request) => (new ApiErrorResponder)($e, $request),
        );
    })->create();
