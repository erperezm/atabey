<?php

namespace App\Shrinkage;

use App\Models\Project;
use App\Models\ShrinkageReason;
use App\Projects\CurrentProject;

/**
 * The usual reasons for losing goods that every project starts with (ATB-7.4), in the language
 * of whoever creates the project. They are only a start: the project edits its own list.
 */
final class DefaultShrinkageReasons
{
    public function __construct(private readonly CurrentProject $current) {}

    /** Gives the project the usual reasons if it has none at all; never touches existing ones. */
    public function ensureFor(Project $project): void
    {
        $this->current->runAs($project, function (): void {
            if (ShrinkageReason::query()->exists()) {
                return;
            }

            /** @var list<string> $names */
            $names = trans('shrinkage.default_reasons');
            foreach ($names as $name) {
                ShrinkageReason::query()->create(['name' => $name]);
            }
        });
    }
}
