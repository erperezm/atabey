<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\User;
use App\Projects\StatsAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Who may see which statistics category (ATB-14.1). Like the members, it is for the admin of the
 * project (or the platform admin) only.
 */
class StatsAccessController extends Controller
{
    public function __construct(private readonly StatsAccess $access) {}

    public function index(Project $project): JsonResponse
    {
        return response()->json([
            'categories' => StatsAccess::CATEGORIES,
            'members' => $this->access->list($project),
        ]);
    }

    /** Sets the categories given to one member on top of their role. */
    public function update(Request $request, Project $project, User $user): JsonResponse
    {
        abort_unless($project->members()->whereKey($user->getKey())->exists(), 404);
        $data = $request->validate([
            'granted' => ['present', 'array'],
            'granted.*' => ['string', Rule::in(StatsAccess::CATEGORIES)],
        ]);

        return response()->json(['granted' => $this->access->set($project, $user, $data['granted'], $request->user()?->id)]);
    }
}
