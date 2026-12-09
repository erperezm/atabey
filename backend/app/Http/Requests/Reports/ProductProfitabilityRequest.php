<?php

namespace App\Http\Requests\Reports;

use App\Export\TableExporter;
use App\Rules\ExistsInProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Which sales the profitability per product covers: a date range and optionally one category (ATB-12.3). */
class ProductProfitabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:reports.view` middleware decides who may.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'category_id' => ['sometimes', 'nullable', 'integer', new ExistsInProject('categories')],
            'format' => ['sometimes', 'nullable', Rule::in(TableExporter::FORMATS)],
        ];
    }
}
