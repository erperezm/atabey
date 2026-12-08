<?php

namespace App\Providers;

use App\Audit\AuditedModels;
use App\Install\InstallerToken;
use App\Install\InstallRecord;
use App\Logs\ErrorLogReader;
use App\Projects\CurrentProject;
use App\Scheduling\SchedulerHeartbeat;
use Dedoc\Scramble\Scramble;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One per request (or per queue job): the project the code is working for.
        $this->app->scoped(CurrentProject::class);

        // Built from config when first needed, so they read the paths set for the environment.
        $this->app->bind(InstallerToken::class, fn () => InstallerToken::fromConfig());
        $this->app->bind(ErrorLogReader::class, fn () => ErrorLogReader::fromConfig());
        $this->app->bind(InstallRecord::class, fn () => InstallRecord::fromConfig());
        $this->app->bind(SchedulerHeartbeat::class, fn () => SchedulerHeartbeat::fromConfig());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // API answers are the resource itself, never wrapped in {"data": …}.
        JsonResource::withoutWrapping();

        // The audit log stores short names for models, not class names (ATB-9.4).
        Relation::morphMap(AuditedModels::MAP);

        $this->configureRateLimiting();
        $this->configureTrustedProxies();
        $this->configureApiDocumentation();
    }

    /** The limit applied to every API route: per signed-in user, or per IP address when signed out. */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute((int) config('atabey.security.api_rate_limit'))
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
    }

    /** Believe the forwarded protocol and address only from proxies the administrator listed. */
    private function configureTrustedProxies(): void
    {
        $proxies = config('atabey.security.trusted_proxies');

        if (is_string($proxies) && $proxies !== '') {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }
    }

    /**
     * Serves the OpenAPI document under /api, the only path Apache sends to Laravel (ATB-0.15).
     *
     * Scramble only opens these pages in the local environment; in production they answer 403.
     * The committed copy in docs/api/openapi.json is the contract for everyone else.
     */
    private function configureApiDocumentation(): void
    {
        Scramble::configure()
            ->expose(ui: 'api/docs', document: 'api/docs.json')
            // Document the API itself, not the pages that show the document.
            ->routes(fn (Route $route) => str_starts_with($route->uri, 'api/') && ! str_starts_with($route->uri, 'api/docs'));
    }
}
