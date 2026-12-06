<?php

use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API routes
|--------------------------------------------------------------------------
|
| Every route here is served under the /api prefix. Business routes are
| grouped by project (/api/projects/{project}/...) once project isolation
| (ATB-0.9) exists.
|
*/

Route::get('/health', HealthController::class)->name('health');
