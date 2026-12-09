<?php

use App\Delivery\DeliveryRunner;
use App\Expenses\RecurringExpenses;
use App\Printing\AgentMonitor;
use App\Printing\PrintJobs;
use App\Projects\PermissionSync;
use App\Scheduling\SchedulerHeartbeat;
use App\Stats\WeeklySummary;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Rebuilds the permission tables from the catalog and the memberships (ATB-2.4). Safe to repeat.
Artisan::command('atabey:sync-permissions', function (PermissionSync $sync) {
    $sync->all();
    $this->info('Permissions are in sync.');
})->purpose('Rebuild project roles and permissions from the catalog and the memberships');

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

// Sends what is in the delivery queue: invoices by email (ATB-13.8).
Schedule::call(fn () => app(DeliveryRunner::class)->run())
    ->name('deliver-documents')
    ->everyMinute()
    ->withoutOverlapping();

// Tells the admins when a print agent has been offline for a while during business hours (ATB-13.15).
Schedule::call(fn () => app(AgentMonitor::class)->check())
    ->name('check-print-agents')
    ->everyMinute()
    ->withoutOverlapping();

// Expires print jobs nobody took and retries the ones an agent left hanging (ATB-13.17).
Schedule::call(fn () => app(PrintJobs::class)->sweep())
    ->name('sweep-print-jobs')
    ->everyMinute()
    ->withoutOverlapping();

// The red alerts of the dashboard, by email every Monday at 7:00 (ATB-14.8).
Schedule::call(fn () => app(WeeklySummary::class)->send())
    ->name('weekly-alert-summary')
    ->weeklyOn(1, '7:00')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

// Creates the drafts of the monthly expenses once their day arrives (ATB-5.9).
Schedule::call(fn () => app(RecurringExpenses::class)->generate())
    ->name('recurring-expenses')
    ->dailyAt('6:00')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();
