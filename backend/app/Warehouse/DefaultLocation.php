<?php

namespace App\Warehouse;

use App\Models\Location;
use App\Models\Project;
use App\Models\Warehouse;
use App\Projects\CurrentProject;

/**
 * The "General" location every warehouse has (ATB-7.1): stock that nobody places anywhere in
 * particular lives there, so there is always somewhere to receive goods.
 */
final class DefaultLocation
{
    public function __construct(
        private readonly CurrentProject $current,
        private readonly DefaultWarehouse $warehouses,
    ) {}

    /** The general location of the project's main warehouse. */
    public function ensureFor(Project $project): Location
    {
        return $this->inWarehouse($this->warehouses->ensureFor($project));
    }

    /** The general location of one warehouse, created on first need. */
    public function inWarehouse(Warehouse $warehouse): Location
    {
        return $this->current->runAs($warehouse->project, fn (): Location => Location::query()
            ->where('warehouse_id', $warehouse->id)->where('is_default', true)->first()
            ?? Location::query()->create([
                'warehouse_id' => $warehouse->id,
                'name' => __('locations.default_name'),
                'is_default' => true,
            ]));
    }
}
