<?php

namespace App\Rules;

use App\Projects\CurrentProject;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/**
 * Validates that a foreign key points to a row of the current project (ADR 0007).
 *
 * Use it instead of `exists:` for every id that comes from the client, so a request in
 * project A can never link to a record of project B.
 *
 *     'product_id' => ['required', new ExistsInProject('products')]
 */
class ExistsInProject implements ValidationRule
{
    public function __construct(private readonly string $table, private readonly string $column = 'id') {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $projectId = app(CurrentProject::class)->id();

        $exists = $projectId !== null
            && (is_int($value) || is_string($value))
            && DB::table($this->table)
                ->where($this->column, $value)
                ->where('project_id', $projectId)
                ->exists();

        if (! $exists) {
            $fail('validation.exists')->translate();
        }
    }
}
