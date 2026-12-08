<?php

namespace App\Parties;

use App\Models\Customer;
use App\Models\Project;
use App\Projects\CurrentProject;

/**
 * The "Internal use" customer every project has (ATB-4.3): what the business consumes itself is
 * recorded as a sale to this customer, so stock and costs stay right and reports can leave it out.
 */
final class InternalCustomer
{
    public function __construct(private readonly CurrentProject $current) {}

    /** The project's internal customer, created on first need (a new project, or an older one). */
    public function ensureFor(Project $project): Customer
    {
        return $this->current->runAs($project, fn (): Customer => Customer::query()->where('is_internal', true)->first()
            ?? Customer::query()->create([
                'name' => __('customers.internal_name'),
                'credit_days' => 0,
                'preferred_channels' => [],
                'is_internal' => true,
            ]));
    }
}
