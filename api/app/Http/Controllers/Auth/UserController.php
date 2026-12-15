<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\License;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\JsonResponse;

class UserController extends Controller
{
    /**
     * Get authenticated user.
     */
    public function current(Request $request): UserResource
    {
        // Eager load active licenses and workspaces to prevent N+1 queries in UserResource
        $user = $request->user()->load([
            'licenses' => /** @param HasMany<License, User> $query */ function (HasMany $query): void {
                $query->active();
            },
            'workspaces' => function (BelongsToMany $query): void {
                $query->withPivot('role');
            }
        ]);

        return new UserResource($user);
    }

    public function deleteAccount(): JsonResponse
    {
        $this->middleware('auth');
        if (Auth::user()->admin) {
            return $this->error([
                'message' => 'Cannot delete an admin. Stay with us 🙏',
            ]);
        }
        Auth::user()->delete();

        return $this->success([
            'message' => 'Sorry to see you go 👋',
        ]);
    }
}
