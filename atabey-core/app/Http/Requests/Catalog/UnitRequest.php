<?php

namespace App\Http\Requests\Catalog;

use App\Models\Unit;
use App\Projects\CurrentProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The data of a unit of measure (ATB-3.2): a name and a short symbol, each unique in the project. */
class UnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:units.*` middleware decides who may.
    }

    protected function prepareForValidation(): void
    {
        foreach (['name', 'symbol'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field))]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $unit = $this->route('unit');
        $unique = fn (string $column) => Rule::unique('units', $column)
            ->where('project_id', app(CurrentProject::class)->id())
            ->ignore($unit instanceof Unit ? $unit->id : null);

        return [
            'name' => ['required', 'string', 'max:60', $unique('name')],
            'symbol' => ['required', 'string', 'max:12', $unique('symbol')],
        ];
    }
}
