<?php

namespace App\Warehouse;

use App\Models\Project;
use App\Models\Warehouse;
use App\Projects\CurrentProject;

/**
 * The main warehouse every project has (ATB-7.1), so there is always somewhere to receive goods.
 * It starts with its own "General" location (see {@see DefaultLocation}).
 */
final class DefaultWarehouse
{
    public function __construct(private readonly CurrentProject $current) {}

    /** The project's main warehouse, created on first need (a new project, or an older one). */
    public function ensureFor(Project $project): Warehouse
    {
        return $this->current->runAs($project, fn (): Warehouse => Warehouse::query()->where('is_default', true)->first()
            ?? Warehouse::query()->create([
                'name' => __('warehouses.default_name'),
                'is_default' => true,
            ]));
    }
}
