<?php

namespace App\Warehouse;

use App\Models\Location;
use App\Models\Project;
use App\Projects\CurrentProject;

/**
 * The "General" location every project has (ATB-7.1): stock that nobody places anywhere in
 * particular lives there, so there is always somewhere to receive goods.
 */
final class DefaultLocation
{
    public function __construct(private readonly CurrentProject $current) {}

    /** The project's default location, created on first need (a new project, or an older one). */
    public function ensureFor(Project $project): Location
    {
        return $this->current->runAs($project, fn (): Location => Location::query()->where('is_default', true)->first()
            ?? Location::query()->create([
                'name' => __('locations.default_name'),
                'is_default' => true,
            ]));
    }
}
