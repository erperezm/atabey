<?php

namespace App\Http\Controllers;

use App\Http\Requests\Catalog\UnitRequest;
use App\Models\Product;
use App\Models\Project;
use App\Models\Unit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Units of measure of a project (ATB-3.2). Every member reads them; operators create and edit;
 * only the project admin deletes (permissions `units.*`, see routes/api.php).
 */
class UnitController extends Controller
{
    /** All units, in alphabetical order. */
    public function index(Project $project): JsonResponse
    {
        return response()->json(
            Unit::query()->orderBy('name')->get()->map(fn (Unit $unit): array => $this->present($unit))->all(),
        );
    }

    public function store(UnitRequest $request, Project $project): JsonResponse
    {
        $unit = Unit::query()->create($request->validated());

        return response()->json($this->present($unit), 201);
    }

    public function update(UnitRequest $request, Project $project, Unit $unit): JsonResponse
    {
        $unit->update($request->validated());

        return response()->json($this->present($unit));
    }

    /** A unit with products is kept: deleted products still count, because they keep their row. */
    public function destroy(Project $project, Unit $unit): Response|JsonResponse
    {
        if (Product::withTrashed()->where('unit_id', $unit->id)->exists()) {
            return response()->json(['message' => __('catalog.unit_in_use')], 409);
        }

        $unit->delete();

        return response()->noContent();
    }

    /**
     * @return array{id: int, name: string, symbol: string}
     */
    private function present(Unit $unit): array
    {
        return ['id' => $unit->id, 'name' => $unit->name, 'symbol' => $unit->symbol];
    }
}
