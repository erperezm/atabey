<?php

use App\Http\Middleware\SetLocaleFromRequest;
use App\Support\ApiErrorResponder;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum SPA mode: cookie session + CSRF for requests from the Angular app.
        $middleware->statefulApi();
        // Global (not just the api group) so that 404s for unknown URLs are translated too.
        $middleware->append(SetLocaleFromRequest::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(
            fn (Throwable $e, Request $request) => (new ApiErrorResponder)($e, $request),
        );
    })->create();
