<?php

namespace App\Http\Requests\Projects;

use App\Models\User;
use App\Projects\ProjectRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Adds someone to a project with a role (ATB-2.2). If the email already belongs to a user they
 * are simply added; otherwise a new user is created, which needs a name and a first password.
 */
class AddMemberRequest extends FormRequest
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
        $isNew = ! User::query()->where('email', (string) $this->input('email'))->exists();

        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(ProjectRole::class)],
            'name' => [Rule::requiredIf($isNew), 'nullable', 'string', 'max:255'],
            'password' => [Rule::requiredIf($isNew), 'nullable', 'string', Password::min(8)],
        ];
    }
}
