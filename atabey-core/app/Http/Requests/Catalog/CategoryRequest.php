<?php

namespace App\Http\Requests\Catalog;

use App\Models\Category;
use App\Projects\CurrentProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The data of a category (ATB-3.1): a name that no other category of the project has. */
class CategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:categories.*` middleware decides who may.
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $category = $this->route('category');

        return [
            'name' => [
                'required', 'string', 'max:80',
                Rule::unique('categories', 'name')
                    ->where('project_id', app(CurrentProject::class)->id())
                    ->ignore($category instanceof Category ? $category->id : null),
            ],
        ];
    }
}
