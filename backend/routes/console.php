<?php

use App\Scheduling\SchedulerHeartbeat;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduled tasks (ATB-0.17)
|--------------------------------------------------------------------------
|
| The hosting has one cron job: `schedule:run` every minute. Everything periodic is declared
| here and Laravel decides what is due. The heartbeat lets the installer and the admin check
| that the cron job works.
|
*/

Schedule::call(fn () => app(SchedulerHeartbeat::class)->beat())
    ->name('scheduler-heartbeat')
    ->everyMinute();
