<?php

namespace App\Http\Requests\Import;

use Illuminate\Foundation\Http\FormRequest;

/** The planilla to import (ATB-5.10) and whether it is only a simulation. */
class PlanillaImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The controller lets only the project's admins in.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'extensions:xlsx', 'max:10240'],
            // A simulation is the default: nothing is saved unless it is explicitly turned off.
            'simulate' => ['sometimes', 'boolean'],
        ];
    }
}
