<?php

namespace App\Http\Controllers;

use App\Http\Requests\Warehouse\LocationRequest;
use App\Models\Location;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Locations of the project's warehouse (ATB-7.1). Every member reads them; only the project
 * admin defines them (permission `locations.manage`, see routes/api.php).
 *
 * The general location can be renamed but never deleted or deactivated. Stock stories (ATB-7.2)
 * must also refuse to delete or deactivate a location that holds stock.
 */
class LocationController extends Controller
{
    /** All locations: the general one first, then alphabetical. */
    public function index(Project $project): JsonResponse
    {
        return response()->json(
            Location::query()->orderByDesc('is_default')->orderBy('name')->get()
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
        $location->update($data);

        return response()->json($this->present($location->refresh()));
    }

    public function destroy(Project $project, Location $location): Response|JsonResponse
    {
        if ($location->is_default) {
            return response()->json(['message' => __('locations.default_protected')], 409);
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
            'name' => $location->name,
            'description' => $location->description,
            'is_default' => $location->is_default,
            'active' => $location->active,
        ];
    }
}
