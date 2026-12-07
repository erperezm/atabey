<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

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
            'language' => $this->language,
            'is_platform_admin' => $this->is_platform_admin,
            'last_project_id' => $this->last_project_id,
            'projects' => $this->memberships(),
        ];
    }

    /**
     * The projects the user belongs to with their role in each, by project name.
     *
     * @return list<array{id: int, name: string, role: string}>
     */
    private function memberships(): array
    {
        return DB::table('project_user')
            ->join('projects', 'projects.id', '=', 'project_user.project_id')
            ->where('project_user.user_id', $this->id)
            ->whereNull('projects.archived_at') // archived projects stay out of the selector
            ->orderBy('projects.name')
            ->get(['projects.id', 'projects.name', 'project_user.role'])
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'role' => (string) $row->role,
            ])
            ->all();
    }
}
