<?php

namespace App\Http\Requests\Warehouse;

use App\Models\Warehouse;
use App\Projects\CurrentProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The data of a warehouse (ATB-7.1): a name unique in the project and an optional note. */
class WarehouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:warehouses.manage` middleware decides who may.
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
        $warehouse = $this->route('warehouse');

        return [
            'name' => [
                'required', 'string', 'max:80',
                Rule::unique('warehouses', 'name')
                    ->where('project_id', app(CurrentProject::class)->id())
                    ->ignore($warehouse instanceof Warehouse ? $warehouse->id : null),
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
