<?php

namespace App\Http\Requests\Projects;

use App\Audit\AuditedModels;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The filters of the audit log screen (ATB-9.4). All of them are optional. */
class AuditLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route is behind `can:audit.view`
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user' => ['sometimes', 'integer'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
            'module' => ['sometimes', 'string', 'max:100'],
            'action' => ['sometimes', 'string', 'max:100'],
            // The history of one record: its type (a short name) and id go together.
            'subject_type' => ['required_with:subject_id', Rule::in(array_keys(AuditedModels::MAP))],
            'subject_id' => ['required_with:subject_type', 'integer'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
