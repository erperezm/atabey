<?php

namespace App\Http\Controllers;

use App\Http\Requests\Warehouse\WarehouseRequest;
use App\Models\Project;
use App\Models\Warehouse;
use App\Rules\ExistsInProject;
use App\Stock\StockLedger;
use App\Warehouse\UserWarehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Warehouses of a project (ATB-7.1). Every member reads them; only the project admin defines
 * them (permission `warehouses.manage`, see routes/api.php).
 *
 * The main warehouse can be renamed but never deleted or deactivated. A warehouse with locations
 * of its own is not deleted, and one that holds stock is neither deleted nor deactivated (ATB-7.2).
 */
class WarehouseController extends Controller
{
    public function __construct(private readonly UserWarehouse $mine, private readonly StockLedger $ledger) {}

    /** All warehouses: the main one first, then alphabetical. `is_mine` marks the asker's own. */
    public function index(Request $request, Project $project): JsonResponse
    {
        $mine = $request->user() === null ? null : $this->mine->for($project, $request->user())->id;

        return response()->json(
            Warehouse::query()->orderByDesc('is_default')->orderBy('name')->get()
                ->map(fn (Warehouse $warehouse): array => $this->present($warehouse) + ['is_mine' => $warehouse->id === $mine])->all(),
        );
    }

    /** Chooses the warehouse the asker works in by default in this project (any member may). */
    public function choose(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', new ExistsInProject('warehouses')],
        ]);
        $warehouse = Warehouse::query()->findOrFail($data['warehouse_id']);
        abort_unless($warehouse->active, 422, __('warehouses.inactive'));
        abort_if($request->user() === null, 401);

        $this->mine->choose($project, $request->user(), $warehouse);

        return response()->json($this->present($warehouse) + ['is_mine' => true]);
    }

    public function store(WarehouseRequest $request, Project $project): JsonResponse
    {
        $warehouse = Warehouse::query()->create($request->validated())->refresh();

        return response()->json($this->present($warehouse), 201);
    }

    public function update(WarehouseRequest $request, Project $project, Warehouse $warehouse): JsonResponse
    {
        $data = $request->validated();
        if ($warehouse->is_default) {
            $data['active'] = true;
        }
        // A warehouse with stock cannot be switched off: nothing could be taken from it any more.
        if (($data['active'] ?? true) === false && $this->ledger->holdsStock(warehouseId: $warehouse->id)) {
            return response()->json(['message' => __('stock.warehouse_has_stock')], 409);
        }
        $warehouse->update($data);

        return response()->json($this->present($warehouse->refresh()));
    }

    public function destroy(Project $project, Warehouse $warehouse): Response|JsonResponse
    {
        if ($warehouse->is_default) {
            return response()->json(['message' => __('warehouses.default_protected')], 409);
        }
        if ($this->ledger->holdsStock(warehouseId: $warehouse->id)) {
            return response()->json(['message' => __('stock.warehouse_has_stock')], 409);
        }
        // Only its general location may remain; that one goes with the warehouse.
        if ($warehouse->locations()->where('is_default', false)->exists()) {
            return response()->json(['message' => __('warehouses.has_locations')], 409);
        }

        $warehouse->locations()->delete();
        $warehouse->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Warehouse $warehouse): array
    {
        return [
            'id' => $warehouse->id,
            'name' => $warehouse->name,
            'description' => $warehouse->description,
            'is_default' => $warehouse->is_default,
            'active' => $warehouse->active,
        ];
    }
}
