<?php

namespace App\Providers;

use App\Install\InstallerToken;
use App\Install\InstallRecord;
use App\Projects\CurrentProject;
use App\Scheduling\SchedulerHeartbeat;
use Dedoc\Scramble\Scramble;
use Illuminate\Routing\Route;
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
        $this->app->bind(InstallRecord::class, fn () => InstallRecord::fromConfig());
        $this->app->bind(SchedulerHeartbeat::class, fn () => SchedulerHeartbeat::fromConfig());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureApiDocumentation();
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
