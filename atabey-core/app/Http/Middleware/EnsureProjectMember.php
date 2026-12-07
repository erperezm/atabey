<?php

namespace App\Http\Middleware;

use App\Models\Project;
use App\Projects\CurrentProject;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards every route under /api/projects/{project} (ADR 0007).
 *
 * Only members may enter. A project that does not exist and a project the user does not belong
 * to answer the same 403, so ids cannot be probed. On success the project becomes the current
 * project, and the route parameter is replaced by the Project model.
 *
 * Even platform administrators need a membership: their power is creating projects and users,
 * not reading business data.
 */
class EnsureProjectMember
{
    public function __construct(private readonly CurrentProject $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $id = $request->route('project');

        $project = ctype_digit((string) $id) ? Project::query()->find((int) $id) : null;

        if ($user === null || $project === null || ! $project->members()->whereKey($user->getKey())->exists()) {
            abort(403);
        }

        $request->route()->setParameter('project', $project);
        $this->current->set($project);

        return $next($request);
    }
}
