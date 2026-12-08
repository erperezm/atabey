<?php

namespace App\Http\Requests\Projects;

use Illuminate\Foundation\Http\FormRequest;

/** The rate a project admin types for a day (ATB-2.7): pesos per US dollar. */
class ExchangeRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // `project.manager` already let only the project admin or platform admin in.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Wide enough for any real rate, narrow enough for DECIMAL(15,6).
            'rate' => ['required', 'numeric', 'gt:0', 'max:999999'],
        ];
    }
}
