<?php

namespace App\Http\Requests\Receivables;

use Illuminate\Foundation\Http\FormRequest;

/** The date range of a customer statement; the whole history when left out (ATB-11.3). */
class StatementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:receivables.view` middleware decides who may.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }
}
