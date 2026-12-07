<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Projects\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The project the user is working in, with their role in it.
 */
class ProjectController extends Controller
{
    public function show(Request $request, Project $project): JsonResponse
    {
        // Remember it, so the next sign-in opens this project (ATB-1.1).
        $user = $request->user();
        if ($user->last_project_id !== $project->id) {
            $user->forceFill(['last_project_id' => $project->id])->saveQuietly();
        }

        $role = $project->roleOf($user);

        return response()->json([
            'id' => $project->id,
            'name' => $project->name,
            'role' => $role?->value,
            // What this user may do here: the UI hides what is not allowed (the API enforces it).
            'permissions' => $role === null ? [] : Permissions::for($role),
        ]);
    }
}
