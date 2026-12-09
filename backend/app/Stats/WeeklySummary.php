<?php

namespace App\Stats;

use App\Mail\WeeklyAlertsMail;
use App\Models\Project;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\ProjectRole;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails the red alerts of the dashboard to the admins of each project (ATB-14.8). The scheduler
 * runs it every Monday morning. It looks at the last 30 days up to yesterday, sends nothing to a
 * project with no alerts, and writes each admin in their own language.
 */
class WeeklySummary
{
    public function __construct(private readonly Dashboard $dashboard, private readonly PeriodResolver $periods, private readonly CurrentProject $current) {}

    /** Sends the summaries; returns how many emails went out. */
    public function send(?Carbon $now = null): int
    {
        $now ??= Carbon::now(config('app.timezone'));
        $period = $this->periods->resolve('custom', $now->copy()->subDays(30)->toDateString(), $now->copy()->subDay()->toDateString(), $now);
        $sent = 0;

        foreach (Project::query()->whereNull('archived_at')->get() as $project) {
            $alerts = $this->current->runAs($project, fn (): array => $this->alerts($period));
            if ($alerts === []) {
                continue;
            }
            $sent += $this->tellAdmins($project, $alerts, $period->to->toDateString());
        }

        return $sent;
    }

    /**
     * The indicators in alert, across the four categories.
     *
     * @return list<array{key: string, value: string, format: string}>
     */
    private function alerts(Period $period): array
    {
        $alerts = [];
        foreach (Dashboard::CATEGORIES as $category) {
            foreach ($this->dashboard->build($category, $period)['indicators'] as $indicator) {
                if ($indicator['alert']) {
                    $alerts[] = ['key' => $indicator['key'], 'value' => $indicator['value'], 'format' => $indicator['format']];
                }
            }
        }

        return $alerts;
    }

    /**
     * @param  list<array{key: string, value: string, format: string}>  $alerts
     */
    private function tellAdmins(Project $project, array $alerts, string $to): int
    {
        $admins = User::query()->where('is_active', true)
            ->whereIn('id', DB::table('project_user')->where('project_id', $project->id)->where('role', ProjectRole::Admin->value)->pluck('user_id'))->get();
        $previous = App::getLocale();
        $link = rtrim((string) config('app.url'), '/')."/projects/{$project->id}/dashboard";
        $sent = 0;
        foreach ($admins as $admin) {
            try {
                App::setLocale($admin->language ?? config('atabey.locales')[0]);
                Mail::to($admin->email)->send(new WeeklyAlertsMail($project->name, $to, $alerts, $link));
                $sent++;
            } catch (Throwable $e) {
                report($e);
            } finally {
                App::setLocale($previous);
            }
        }

        return $sent;
    }
}
