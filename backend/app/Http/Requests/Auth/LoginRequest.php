<?php

namespace App\Http\Requests\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Cache\RateLimiter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Email and password of a sign-in attempt, with the lockout rule: 5 failed attempts in one
 * minute lock that email (from that address) for the rest of the minute (ATB-1.1).
 */
class LoginRequest extends FormRequest
{
    private const MAX_ATTEMPTS = 5;

    private const LOCK_SECONDS = 60;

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
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Signs the user in or throws a validation error.
     *
     * Wrong password, unknown email and deactivated user all answer the same message, so the
     * response never reveals which emails exist.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $credentials = ['email' => $this->string('email')->toString(), 'password' => $this->string('password')->toString(), 'is_active' => true];

        if (! Auth::guard('web')->attempt($credentials)) {
            $this->limiter()->hit($this->throttleKey(), self::LOCK_SECONDS);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        $this->limiter()->clear($this->throttleKey());
    }

    private function ensureIsNotRateLimited(): void
    {
        if (! $this->limiter()->tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout($this));

        $seconds = $this->limiter()->availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', ['seconds' => $seconds]),
        ])->status(429);
    }

    private function limiter(): RateLimiter
    {
        return app(RateLimiter::class);
    }

    private function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')->toString()).'|'.$this->ip());
    }
}
