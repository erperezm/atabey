<?php

namespace App\Http\Requests\Install;

use App\Install\DatabaseSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Data typed in the installer wizard. The token was already checked by the middleware.
 */
class InstallRequest extends FormRequest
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
            'database' => ['required', 'array'],
            'database.host' => ['required', 'string', 'max:255'],
            'database.port' => ['required', 'integer', 'between:1,65535'],
            'database.database' => ['required', 'string', 'max:64'],
            'database.username' => ['required', 'string', 'max:80'],
            'database.password' => ['present', 'nullable', 'string', 'max:255'],
            'app_url' => ['required', 'url:http,https', 'max:255'],
            'locale' => ['required', 'in:'.implode(',', config('atabey.locales'))],
            'admin' => ['required', 'array'],
            'admin.name' => ['required', 'string', 'max:255'],
            'admin.email' => ['required', 'email', 'max:255'],
            'admin.password' => ['required', 'string', Password::min(10)->letters()->numbers()],
        ];
    }

    public function databaseSettings(): DatabaseSettings
    {
        $data = $this->validated('database');

        return new DatabaseSettings(
            $data['host'],
            (int) $data['port'],
            $data['database'],
            $data['username'],
            (string) ($data['password'] ?? ''),
        );
    }

    /**
     * @return array{name: string, email: string, password: string}
     */
    public function adminData(): array
    {
        return $this->validated('admin');
    }
}
