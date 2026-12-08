<?php

namespace App\Http\Controllers;

use App\Http\Requests\Warehouse\LocationRequest;
use App\Models\Location;
use App\Models\Project;
use App\Models\PurchaseLine;
use App\Stock\StockLedger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Locations of the warehouses of a project (ATB-7.1). Every member reads them; only the project
 * admin defines them (permission `locations.manage`, see routes/api.php).
 *
 * The general location can be renamed but never deleted or deactivated. Stock stories (ATB-7.2)
 * must also refuse to delete or deactivate a location that holds stock.
 */
class LocationController extends Controller
{
    public function __construct(private readonly StockLedger $ledger) {}

    /** All locations (or those of `warehouse_id`): per warehouse, the general one first, then alphabetical. */
    public function index(Request $request, Project $project): JsonResponse
    {
        return response()->json(
            Location::query()
                ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $request->integer('warehouse_id')))
                ->orderBy('warehouse_id')->orderByDesc('is_default')->orderBy('name')->get()
                ->map(fn (Location $location): array => $this->present($location))->all(),
        );
    }

    public function store(LocationRequest $request, Project $project): JsonResponse
    {
        $location = Location::query()->create($request->validated())->refresh();

        return response()->json($this->present($location), 201);
    }

    public function update(LocationRequest $request, Project $project, Location $location): JsonResponse
    {
        $data = $request->validated();
        if ($location->is_default) {
            $data['active'] = true;
        }
        // A location with stock cannot be switched off: nothing could be taken from it any more.
        if (($data['active'] ?? true) === false && $this->ledger->holdsStock(locationId: $location->id)) {
            return response()->json(['message' => __('stock.location_has_stock')], 409);
        }
        $location->update($data);

        return response()->json($this->present($location->refresh()));
    }

    public function destroy(Project $project, Location $location): Response|JsonResponse
    {
        if ($location->is_default) {
            return response()->json(['message' => __('locations.default_protected')], 409);
        }

        if ($this->ledger->holdsStock(locationId: $location->id)) {
            return response()->json(['message' => __('stock.location_has_stock')], 409);
        }
        // A location used by a purchase line is kept, so the document still says where goods went.
        if (PurchaseLine::query()->where('location_id', $location->id)->exists()) {
            return response()->json(['message' => __('locations.in_use')], 409);
        }

        $location->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Location $location): array
    {
        return [
            'id' => $location->id,
            'warehouse_id' => $location->warehouse_id,
            'name' => $location->name,
            'description' => $location->description,
            'is_default' => $location->is_default,
            'active' => $location->active,
        ];
    }
}
