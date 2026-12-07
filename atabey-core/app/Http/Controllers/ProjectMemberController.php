<?php

namespace App\Http\Controllers;

use App\Http\Requests\Projects\AddMemberRequest;
use App\Http\Requests\Projects\ChangeMemberRoleRequest;
use App\Models\Project;
use App\Models\User;
use App\Projects\Members;
use App\Projects\ProjectRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Who belongs to a project and with which role (ATB-2.2). The routes sit behind
 * `project.manager`: the platform admin, or the admin of that project, and nobody else — so a
 * project admin only ever manages the members of their own projects.
 */
class ProjectMemberController extends Controller
{
    public function __construct(private readonly Members $members) {}

    public function index(Project $project): JsonResponse
    {
        return response()->json($this->members->list($project));
    }

    public function store(AddMemberRequest $request, Project $project): JsonResponse
    {
        $user = User::query()->where('email', $request->validated('email'))->first();

        // An email nobody has used yet becomes a new user (the password is hashed by the model's
        // cast); they can change it from their profile.
        $user ??= User::query()->create([
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'password' => $request->validated('password'),
        ]);

        $this->members->add($project, $user, ProjectRole::from($request->validated('role')));

        return response()->json($this->members->find($project, $user), 201);
    }

    /** Removes the member from this project only; their user and history stay (ATB-2.5). */
    public function destroy(Project $project, User $user): Response
    {
        abort_unless($project->members()->whereKey($user->getKey())->exists(), 404);

        $this->members->remove($project, $user);

        return response()->noContent();
    }

    public function update(ChangeMemberRoleRequest $request, Project $project, User $user): JsonResponse
    {
        abort_unless($project->members()->whereKey($user->getKey())->exists(), 404);

        $this->members->changeRole($project, $user, ProjectRole::from($request->validated('role')));

        return response()->json($this->members->find($project, $user));
    }
}
