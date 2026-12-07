<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Deactivating and reactivating users, for the platform admin only (ATB-2.5).
 *
 * Users are never deleted: their records and audit entries keep their name. A deactivated user
 * cannot sign in and any open session stops working on its next request (`user.active`).
 */
class UserController extends Controller
{
    /**
     * Every user with how many projects they belong to.
     */
    public function index(): JsonResponse
    {
        $users = User::query()->withCount('projects')->orderBy('name')->get()
            ->map(fn (User $user): array => $this->present($user));

        return response()->json($users->values());
    }

    public function deactivate(Request $request, User $user): JsonResponse
    {
        if ($request->user()?->is($user)) {
            throw ValidationException::withMessages(['user' => [__('users.self')]]);
        }

        // Someone must still be able to administer the platform.
        $othersLeft = User::query()->where('is_platform_admin', true)->where('is_active', true)
            ->whereKeyNot($user->getKey())->exists();
        if ($user->is_platform_admin && ! $othersLeft) {
            throw ValidationException::withMessages(['user' => [__('users.last_platform_admin')]]);
        }

        $user->forceFill(['is_active' => false])->save();

        return response()->json($this->present($user->loadCount('projects')));
    }

    public function activate(User $user): JsonResponse
    {
        $user->forceFill(['is_active' => true])->save();

        return response()->json($this->present($user->loadCount('projects')));
    }

    /**
     * @return array{id: int, name: string, email: string, is_active: bool, is_platform_admin: bool, projects_count: int}
     */
    private function present(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_active' => $user->is_active,
            'is_platform_admin' => $user->is_platform_admin,
            'projects_count' => (int) $user->getAttribute('projects_count'),
        ];
    }
}
