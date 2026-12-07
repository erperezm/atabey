<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Lets the signed-in user change their own password by proving they know the current one
 * (ATB-1.3). Every other session of that user ends; this one stays signed in.
 */
class PasswordController extends Controller
{
    public function update(ChangePasswordRequest $request): Response
    {
        $password = $request->validated('password');

        // The `password` cast hashes it. Recording the new hash in this session keeps it signed
        // in, while `session.password` ends every other session still carrying the old hash.
        $request->user()->forceFill(['password' => $password])->save();
        Auth::guard('web')->logoutOtherDevices($password);

        return response()->noContent();
    }
}
