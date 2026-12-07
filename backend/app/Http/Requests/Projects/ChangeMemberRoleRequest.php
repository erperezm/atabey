<?php

namespace App\Http\Requests\Projects;

use App\Projects\ProjectRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The new role of a member (ATB-2.2). */
class ChangeMemberRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // `project.manager` middleware already decided.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['role' => ['required', Rule::enum(ProjectRole::class)]];
    }
}
