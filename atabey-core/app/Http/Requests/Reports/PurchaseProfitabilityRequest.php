<?php

namespace App\Http\Requests\Reports;

use App\Export\TableExporter;
use App\Rules\ExistsInProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Which purchases the profitability report covers: a date range and optionally one purchase (ATB-12.1). */
class PurchaseProfitabilityRequest extends FormRequest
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
            'purchase_id' => ['sometimes', 'nullable', 'integer', new ExistsInProject('purchases')],
            'format' => ['sometimes', 'nullable', Rule::in(TableExporter::FORMATS)],
        ];
    }
}
