<?php

namespace App\Http\Requests\Payables;

use App\Payables\PayableStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What the payables list accepts to search, filter and page (ATB-10.1). All is optional. */
class PayableListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:payables.view` middleware decides who may.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', Rule::enum(PayableStatus::class)],
            // Only what is owed and past its due date.
            'overdue' => ['sometimes', 'boolean'],
            'supplier_id' => ['sometimes', 'nullable', 'integer'],
            'due_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'due_to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:due_from'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
