<?php

namespace App\Warehouse;

use App\Models\Project;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;

/**
 * The warehouse a member works in by default inside a project (ATB-7.1). Documents such as a
 * purchase propose it for their lines; without a choice (or when the chosen one was switched
 * off) it is the project's main warehouse.
 */
final class UserWarehouse
{
    public function __construct(private readonly DefaultWarehouse $main) {}

    public function for(Project $project, User $user): Warehouse
    {
        $id = DB::table('project_user')->where('project_id', $project->id)
            ->where('user_id', $user->id)->value('warehouse_id');
        $chosen = $id === null ? null : Warehouse::query()->where('active', true)->find($id);

        return $chosen ?? $this->main->ensureFor($project);
    }

    public function choose(Project $project, User $user, Warehouse $warehouse): void
    {
        DB::table('project_user')->where('project_id', $project->id)
            ->where('user_id', $user->id)->update(['warehouse_id' => $warehouse->id]);
    }
}
