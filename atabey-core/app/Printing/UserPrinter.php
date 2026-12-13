<?php

namespace App\Printing;

use App\Models\PrintAgent;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The printer a member uses by default inside a project (ATB-13.16). It is kept in the membership,
 * so the same person can have a different one in each project. A printer that was cut off no longer
 * counts as the default.
 */
final class UserPrinter
{
    /** The member's default printer, or null when there is none or it cannot print any more. */
    public function for(Project $project, User $user): ?PrintAgent
    {
        $id = DB::table('project_user')->where('project_id', $project->id)
            ->where('user_id', $user->id)->value('print_agent_id');
        $agent = $id === null ? null : PrintAgent::query()->find($id);

        return $agent !== null && $agent->status() === AgentStatus::Paired ? $agent : null;
    }

    public function choose(Project $project, User $user, ?PrintAgent $agent): void
    {
        DB::table('project_user')->where('project_id', $project->id)
            ->where('user_id', $user->id)->update(['print_agent_id' => $agent?->id]);
    }
}
