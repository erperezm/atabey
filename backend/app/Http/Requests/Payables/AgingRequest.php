<?php

namespace App\Http\Requests\Payables;

use Illuminate\Foundation\Http\FormRequest;

/** The day the aging of the debts is measured on; today when left out (ATB-10.4). */
class AgingRequest extends FormRequest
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
        return ['as_of' => ['sometimes', 'nullable', 'date_format:Y-m-d']];
    }
}
