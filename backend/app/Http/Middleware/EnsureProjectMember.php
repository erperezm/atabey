<?php

namespace App\Http\Middleware;

use App\Models\Project;
use App\Projects\CurrentProject;
use Closure;
use Illuminate\Http\Request;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards every route under /api/projects/{project} (ADR 0007).
 *
 * Only members may enter. A project that does not exist and a project the user does not belong
 * to answer the same 403, so ids cannot be probed. On success the project becomes the current
 * project, and the route parameter is replaced by the Project model.
 *
 * An archived project answers 423 (locked) to anything that would change it.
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

        // An archived project can be read (reports, backup) but nothing in it can change.
        abort_if($project->isArchived() && ! $request->isMethodSafe(), 423);

        $request->route()->setParameter('project', $project);
        $this->current->set($project);
        // Roles and permissions are looked up in this project (spatie teams).
        app(PermissionRegistrar::class)->setPermissionsTeamId($project->getKey());
        // The user object caches its roles; drop them so they are read for this project.
        $user?->unsetRelation('roles')->unsetRelation('permissions');

        return $next($request);
    }
}
