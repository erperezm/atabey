<?php

namespace App\Http\Middleware;

use App\Models\PrintAgent;
use App\Models\Project;
use App\Printing\PrintAgents;
use App\Projects\CurrentProject;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a print agent in with its bearer token (ATB-13.14). The agent becomes the request's `agent`
 * attribute and its project the current project, so everything it reads is that project's. An
 * unknown, revoked or missing token answers 401. Each call counts as being seen.
 */
class AuthenticateAgent
{
    public function __construct(private readonly PrintAgents $agents, private readonly CurrentProject $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        $agent = $token === null ? null : $this->agents->byToken($token);
        $project = $agent === null ? null : Project::query()->find($agent->project_id);
        abort_if($agent === null || $project === null, 401);

        $this->touch($agent);
        $request->attributes->set('agent', $agent);
        $this->current->set($project);

        return $next($request);
    }

    /** Notes the call without going through the model: a heartbeat every few seconds must not fill the audit log. */
    private function touch(PrintAgent $agent): void
    {
        DB::table('print_agents')->where('id', $agent->id)->update(['last_seen_at' => Carbon::now()]);
    }
}
