<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProjectRequest;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Projects are created, edited and archived by the platform admin only (ATB-2.1). The routes
 * sit behind the `platform.admin` middleware. Creating a project does not make the admin a
 * member: who works in it is decided with the memberships (ATB-2.2).
 */
class ProjectController extends Controller
{
    /** Archived projects are hidden unless `?include_archived=1` asks for them. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $projects = Project::query()
            ->withCount('members')
            ->when(! $request->boolean('include_archived'), fn ($query) => $query->active())
            ->orderBy('name')
            ->get();

        return ProjectResource::collection($projects);
    }

    public function store(ProjectRequest $request): ProjectResource
    {
        $project = Project::query()->create($request->validated());

        return new ProjectResource($project->refresh());
    }

    public function show(Project $project): ProjectResource
    {
        return new ProjectResource($project);
    }

    public function update(ProjectRequest $request, Project $project): ProjectResource
    {
        $project->fill($request->validated())->save();

        return new ProjectResource($project);
    }

    /** Makes the project read-only and hides it from the selector. */
    public function archive(Project $project): ProjectResource
    {
        $project->forceFill(['archived_at' => $project->archived_at ?? now()])->save();

        return new ProjectResource($project);
    }

    public function restore(Project $project): ProjectResource
    {
        $project->forceFill(['archived_at' => null])->save();

        return new ProjectResource($project);
    }
}
