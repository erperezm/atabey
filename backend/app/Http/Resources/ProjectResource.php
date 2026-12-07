<?php

namespace App\Http\Resources;

use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A project as the platform admin sees it in the project list and form (ATB-2.1).
 *
 * @mixin Project
 */
class ProjectResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'tax_id' => $this->tax_id,
            'address' => $this->address,
            'base_currency' => $this->base_currency->value,
            'archived' => $this->isArchived(),
            'members_count' => $this->members_count ?? $this->members()->count(),
        ];
    }
}
