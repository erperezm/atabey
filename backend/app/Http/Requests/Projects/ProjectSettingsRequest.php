<?php

namespace App\Http\Requests\Projects;

use App\Projects\ProfitMethod;
use App\Projects\ProrationMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The defaults a project admin sets for the business (ATB-2.6). Only the fields sent change.
 */
class ProjectSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // `project.manager` already let only the project admin or platform admin in.
    }

    /**
     * A margin of 100% or more would need an infinite price (markup has no such limit), so
     * check the method and the percentage together, counting what is already stored.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $project = $this->route('project');
            $method = (string) $this->input('profit_method', $project?->profit_method->value);
            $percent = (float) $this->input('profit_percent', $project?->profit_percent);

            if ($method === ProfitMethod::Margin->value && $percent >= 100) {
                $validator->errors()->add('profit_percent', __('validation.margin_below_100'));
            }
        }];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'profit_method' => ['sometimes', Rule::enum(ProfitMethod::class)],
            'profit_percent' => ['sometimes', 'numeric', 'min:0', 'max:1000'],
            'itbis_rate' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'prices_include_itbis' => ['sometimes', 'boolean'],
            'proration_method' => ['sometimes', Rule::enum(ProrationMethod::class)],
            'expiry_warning_days' => ['sometimes', 'integer', 'min:0', 'max:3650'],
        ];
    }
}
