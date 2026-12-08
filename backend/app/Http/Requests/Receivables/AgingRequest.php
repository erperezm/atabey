<?php

namespace App\Http\Requests\Receivables;

use Illuminate\Foundation\Http\FormRequest;

/** The day the aging of what customers owe is measured on; today when left out (ATB-11.4). */
class AgingRequest extends FormRequest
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
        return ['as_of' => ['sometimes', 'nullable', 'date_format:Y-m-d']];
    }
}
