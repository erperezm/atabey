<?php

namespace App\Http\Requests\Warehouse;

use App\Models\Location;
use App\Projects\CurrentProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The data of a warehouse location (ATB-7.1): a name unique in the project and an optional note. */
class LocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:locations.manage` middleware decides who may.
    }

    protected function prepareForValidation(): void
    {
        foreach (['name', 'description'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim($this->input($field));
                $this->merge([$field => $value === '' && $field === 'description' ? null : $value]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $location = $this->route('location');

        return [
            'name' => [
                'required', 'string', 'max:80',
                Rule::unique('locations', 'name')
                    ->where('project_id', app(CurrentProject::class)->id())
                    ->ignore($location instanceof Location ? $location->id : null),
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
