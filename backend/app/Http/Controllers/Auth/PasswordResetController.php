<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * "I forgot my password" by email (ATB-1.4). The link is valid for 60 minutes and works once.
 *
 * Asking for a link always gets the same answer, whether or not the email belongs to a user,
 * so the form cannot be used to find out who has an account. Deactivated users get no link.
 */
class PasswordResetController extends Controller
{
    public function sendLink(ForgotPasswordRequest $request): Response
    {
        Password::sendResetLink([
            'email' => $request->validated('email'),
            'is_active' => true,
        ]);

        return response()->noContent();
    }

    public function reset(ResetPasswordRequest $request): Response
    {
        $status = Password::reset(
            [...$request->safe()->only(['email', 'token', 'password']), 'is_active' => true],
            function (User $user, string $password): void {
                // A new remember token and password hash end every session still open.
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => [__($status)]]);
        }

        return response()->noContent();
    }
}
