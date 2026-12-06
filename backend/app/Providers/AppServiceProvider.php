<?php

namespace App\Providers;

use App\Install\InstallerToken;
use App\Install\InstallRecord;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Built from config when first needed, so they read the paths set for the environment.
        $this->app->bind(InstallerToken::class, fn () => InstallerToken::fromConfig());
        $this->app->bind(InstallRecord::class, fn () => InstallRecord::fromConfig());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
