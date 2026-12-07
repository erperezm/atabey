<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signed-in user as the Angular app needs it: who they are and where they can work.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'is_platform_admin' => $this->is_platform_admin,
            'last_project_id' => $this->last_project_id,
            'projects' => $this->projects()->orderBy('projects.name')->get()->map(fn ($project) => [
                'id' => $project->id,
                'name' => $project->name,
                'role' => $project->pivot->role,
            ])->all(),
        ];
    }
}
