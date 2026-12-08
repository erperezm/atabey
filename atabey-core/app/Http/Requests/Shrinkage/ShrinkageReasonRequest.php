<?php

namespace App\Http\Requests\Shrinkage;

use App\Models\ShrinkageReason;
use App\Projects\CurrentProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The data of a shrinkage reason (ATB-7.4): a name unique in the project. */
class ShrinkageReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route's `can:shrinkage_reasons.*` middleware decides who may.
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $reason = $this->route('shrinkageReason');

        return [
            'name' => [
                'required', 'string', 'max:80',
                Rule::unique('shrinkage_reasons', 'name')
                    ->where('project_id', app(CurrentProject::class)->id())
                    ->ignore($reason instanceof ShrinkageReason ? $reason->id : null),
            ],
        ];
    }
}
