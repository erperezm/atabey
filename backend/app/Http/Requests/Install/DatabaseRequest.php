<?php

namespace App\Http\Requests\Install;

use App\Install\DatabaseSettings;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Connection data typed in the wizard, to test it before installing.
 */
class DatabaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'host' => ['required', 'string', 'max:255'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'database' => ['required', 'string', 'max:64'],
            'username' => ['required', 'string', 'max:80'],
            'password' => ['present', 'nullable', 'string', 'max:255'],
        ];
    }

    public function databaseSettings(): DatabaseSettings
    {
        $data = $this->validated();

        return new DatabaseSettings(
            $data['host'],
            (int) $data['port'],
            $data['database'],
            $data['username'],
            (string) ($data['password'] ?? ''),
        );
    }
}
