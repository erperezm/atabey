<?php

namespace App\Printing;

use App\Mail\AgentOfflineMail;
use App\Models\PrintAgent;
use App\Models\Project;
use App\Models\User;
use App\Projects\CurrentProject;
use App\Projects\ProjectRole;
use App\Projects\ProjectScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Watches the paired print agents from the scheduler (ATB-13.15). An agent that has not been seen
 * for a while during business hours is reported once to the admins of its project; when it is seen
 * again the mark is cleared, so the next outage is reported too.
 */
class AgentMonitor
{
    /** Looks at every paired agent; returns how many alerts were sent. */
    public function check(?Carbon $now = null): int
    {
        $now ??= Carbon::now(config('app.timezone'));
        $limit = $now->copy()->subMinutes((int) config('printing.offline_alert_minutes'));
        $sent = 0;

        $agents = PrintAgent::query()->withoutGlobalScope(ProjectScope::class)->whereNotNull('token_hash')->whereNull('revoked_at')->get();
        foreach ($agents as $agent) {
            $project = Project::query()->find($agent->project_id);
            if ($project === null) {
                continue;
            }
            app(CurrentProject::class)->runAs($project, function () use ($agent, $project, $limit, $now, &$sent): void {
                $seen = $agent->last_seen_at;
                if ($seen !== null && $seen->gt($limit)) {
                    // Back, or never gone for long enough: the next outage is a new one.
                    if ($agent->offline_alerted_at !== null) {
                        $agent->forceFill(['offline_alerted_at' => null])->save();
                    }

                    return;
                }
                if ($agent->offline_alerted_at !== null || ! $this->inBusinessHours($now)) {
                    return;
                }
                $minutes = (int) config('printing.offline_alert_minutes');
                if ($this->tellAdmins($project, $agent, $minutes) > 0) {
                    $agent->forceFill(['offline_alerted_at' => $now])->save();
                    $sent++;
                }
            });
        }

        return $sent;
    }

    private function inBusinessHours(Carbon $now): bool
    {
        /** @var array{days: list<int>, start_hour: int, end_hour: int} $hours */
        $hours = config('printing.business_hours');

        return in_array($now->dayOfWeekIso, $hours['days'], true)
            && $now->hour >= $hours['start_hour'] && $now->hour < $hours['end_hour'];
    }

    /** Emails the active admins, each in their language; returns how many were sent. */
    private function tellAdmins(Project $project, PrintAgent $agent, int $minutes): int
    {
        $admins = User::query()->where('is_active', true)
            ->whereIn('id', DB::table('project_user')->where('project_id', $project->id)->where('role', ProjectRole::Admin->value)->pluck('user_id'))
            ->get();
        $previous = App::getLocale();
        $sent = 0;
        foreach ($admins as $admin) {
            try {
                App::setLocale($admin->language ?? config('atabey.locales')[0]);
                Mail::to($admin->email)->send(new AgentOfflineMail($agent->alias, $project->name, $minutes));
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
