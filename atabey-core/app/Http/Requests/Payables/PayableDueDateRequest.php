<?php

namespace App\Http\Requests\Payables;

use Illuminate\Foundation\Http\FormRequest;

/** A new due date for a payable (ATB-10.1: the date from the supplier's credit days is editable). */
class PayableDueDateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:payables.correct` middleware decides who may.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['due_date' => ['required', 'date_format:Y-m-d']];
    }
}
