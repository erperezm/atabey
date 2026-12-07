<?php

namespace App\Providers;

use App\Install\InstallerToken;
use App\Install\InstallRecord;
use App\Logs\ErrorLogReader;
use App\Projects\CurrentProject;
use App\Scheduling\SchedulerHeartbeat;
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
        //
    }
}
