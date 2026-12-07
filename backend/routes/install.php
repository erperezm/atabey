<?php

use App\Http\Controllers\Install\InstallController;
use App\Http\Middleware\RequireInstallerToken;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web installer routes (ATB-0.8)
|--------------------------------------------------------------------------
|
| Served under /api/install WITHOUT the api middleware group: no session, no CSRF and
| no cache table, because none of them exist before the installation. Every route except
| "status" needs the installer token.
|
*/

Route::get('/status', [InstallController::class, 'status'])->name('install.status');

Route::middleware(RequireInstallerToken::class)->group(function (): void {
    Route::post('/requirements', [InstallController::class, 'requirements'])->name('install.requirements');
    Route::post('/database', [InstallController::class, 'testDatabase'])->name('install.database');
    Route::post('/', [InstallController::class, 'install'])->name('install.run');
    Route::post('/scheduler', [InstallController::class, 'scheduler'])->name('install.scheduler');
    Route::post('/update', [InstallController::class, 'update'])->name('install.update');
});
