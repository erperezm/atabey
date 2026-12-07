<?php

namespace App\Providers;

use App\Install\InstallerToken;
use App\Install\InstallRecord;
use App\Logs\ErrorLogReader;
use App\Projects\CurrentProject;
use App\Scheduling\SchedulerHeartbeat;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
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
        $this->configureRateLimiting();
        $this->configureTrustedProxies();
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
}
