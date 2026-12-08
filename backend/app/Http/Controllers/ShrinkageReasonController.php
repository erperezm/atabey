<?php

namespace App\Http\Controllers;

use App\Http\Requests\Shrinkage\ShrinkageReasonRequest;
use App\Models\Project;
use App\Models\Shrinkage;
use App\Models\ShrinkageReason;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * The reasons for losing goods a project offers (ATB-7.4). Every member reads them; operators
 * create and rename; only the project admin deletes (permissions `shrinkage_reasons.*`).
 */
class ShrinkageReasonController extends Controller
{
    /** All reasons, in alphabetical order. */
    public function index(Project $project): JsonResponse
    {
        return response()->json(
            ShrinkageReason::query()->orderBy('name')->get()->map(fn (ShrinkageReason $r): array => $this->present($r))->all(),
        );
    }

    public function store(ShrinkageReasonRequest $request, Project $project): JsonResponse
    {
        $reason = ShrinkageReason::query()->create($request->validated());

        return response()->json($this->present($reason), 201);
    }

    public function update(ShrinkageReasonRequest $request, Project $project, ShrinkageReason $shrinkageReason): JsonResponse
    {
        $shrinkageReason->update($request->validated());

        return response()->json($this->present($shrinkageReason));
    }

    /** A reason with records is kept, so no record ever loses its reason. */
    public function destroy(Project $project, ShrinkageReason $shrinkageReason): Response|JsonResponse
    {
        if (Shrinkage::query()->where('shrinkage_reason_id', $shrinkageReason->id)->exists()) {
            return response()->json(['message' => __('shrinkage.reason_in_use')], 409);
        }

        $shrinkageReason->delete();

        return response()->noContent();
    }

    /**
     * @return array{id: int, name: string}
     */
    private function present(ShrinkageReason $reason): array
    {
        return ['id' => $reason->id, 'name' => $reason->name];
    }
}
