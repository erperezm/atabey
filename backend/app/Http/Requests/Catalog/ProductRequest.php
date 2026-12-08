<?php

namespace App\Http\Requests\Catalog;

use App\Models\Product;
use App\Models\Project;
use App\Projects\CurrentProject;
use App\Projects\ProfitMethod;
use App\Rules\ExistsInProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** The data of a product (ATB-3.3). Category and unit must belong to this project. */
class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:products.*` middleware decides who may.
    }

    protected function prepareForValidation(): void
    {
        foreach (['code', 'name'] as $field) {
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
        $product = $this->route('product');

        return [
            // The code is unique among every product the project ever had, deleted ones included.
            'code' => [
                'required', 'string', 'max:40', 'regex:/^\S+$/u',
                Rule::unique('products', 'code')
                    ->where('project_id', app(CurrentProject::class)->id())
                    ->ignore($product instanceof Product ? $product->id : null),
            ],
            'name' => ['required', 'string', 'max:160'],
            'category_id' => ['required', 'integer', new ExistsInProject('categories')],
            'unit_id' => ['required', 'integer', new ExistsInProject('units')],
            'weight_per_unit' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'itbis_applies' => ['required', 'boolean'],
            'tracks_expiry' => ['required', 'boolean'],
            'min_stock' => ['required', 'numeric', 'min:0', 'max:99999999999'],
            'profit_percent' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'sale_price' => ['nullable', 'numeric', 'min:0', 'max:99999999999', 'decimal:0,4'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * With the margin method a percentage of 100 or more would give no price at all.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $percent = $this->input('profit_percent');
            $project = $this->route('project');

            if ($percent !== null && $percent !== ''
                && $project instanceof Project
                && $project->profit_method === ProfitMethod::Margin
                && (float) $percent >= 100) {
                $validator->errors()->add('profit_percent', __('validation.margin_below_100'));
            }
        }];
    }
}
