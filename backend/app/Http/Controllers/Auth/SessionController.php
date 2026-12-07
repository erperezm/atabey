<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Sign in, sign out and "who am I" for the Angular app, with Sanctum in SPA mode: the session
 * lives in a cookie and the CSRF token protects every mutating request (ATB-1.1).
 */
class SessionController extends Controller
{
    public function store(LoginRequest $request): UserResource
    {
        $request->authenticate();

        // A new session id on every sign-in prevents session fixation.
        $request->session()->regenerate();

        return new UserResource($request->user());
    }

    public function show(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function destroy(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(null, 204);
    }
}
