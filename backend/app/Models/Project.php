<?php

namespace App\Models;

use App\Projects\ProjectRole;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * An independent business unit. Every business record belongs to exactly one project
 * (ADR 0007); people reach it only through a membership.
 */
#[Fillable(['name'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    /**
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    /** Role of the user in this project, or null when they are not a member. */
    public function roleOf(User $user): ?ProjectRole
    {
        $role = $this->members()->whereKey($user->getKey())->value('project_user.role');

        return $role === null ? null : ProjectRole::from($role);
    }
}
