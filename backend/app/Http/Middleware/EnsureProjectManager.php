<?php

namespace App\Http\Middleware;

use App\Models\Project;
use App\Projects\CurrentProject;
use App\Projects\ProjectRole;
use Closure;
use Illuminate\Http\Request;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the routes that manage who belongs to a project (ATB-2.2).
 *
 * Let through: the platform administrator (even without a membership, because creating users
 * is part of their job) and the admin of that very project. Everyone else, and a project that
 * does not exist, get the same 403. Changing an archived project answers 423 like any other.
 */
class EnsureProjectManager
{
    public function __construct(private readonly CurrentProject $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $id = $request->route('project');

        $project = ctype_digit((string) $id) ? Project::query()->find((int) $id) : null;

        $allowed = $user !== null && $project !== null
            && ($user->is_platform_admin || $project->roleOf($user) === ProjectRole::Admin);

        abort_unless($allowed, 403);
        abort_if($project->isArchived() && ! $request->isMethodSafe(), 423);

        $request->route()->setParameter('project', $project);
        $this->current->set($project);
        app(PermissionRegistrar::class)->setPermissionsTeamId($project->getKey());
        // The user object caches its roles; drop them so they are read for this project.
        $user->unsetRelation('roles')->unsetRelation('permissions');

        return $next($request);
    }
}
