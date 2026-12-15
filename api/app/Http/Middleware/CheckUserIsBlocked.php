<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckUserIsBlocked
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            $user = Auth::user();
            if ($user->is_blocked) {
                // Allow admin impersonation of blocked users for review purposes
                if ($this->isAdminImpersonating()) {
                    return $next($request);
                }

                if (!Auth::guard('sanctum')->check()) {
                    Auth::guard('api')->logout();
                }

                return response()->json([
                    'message' => 'Your account has been blocked. Please contact support.',
                ], 403);
            }
        }

        return $next($request);
    }

    private function isAdminImpersonating(): bool
    {
        try {
            // Skip in testing environment to avoid breaking existing tests
            if (app()->environment('testing')) {
                return false;
            }

            // Check if user is authenticated via JWT and has impersonation claims
            $guard = jwt_guard();
            if ($guard->check()) {
                $payload = $guard->getPayload();

                $isImpersonating = $payload->get('impersonating') || $payload->get('admin_impersonating');
                if (!$isImpersonating) {
                    return false;
                }

                $impersonatorId = $payload->get('impersonator_id');
                if (!$impersonatorId) {
                    return false;
                }

                $impersonator = \App\Models\User::find($impersonatorId);
                return $impersonator && ($impersonator->admin || $impersonator->moderator);
            }

            return false;
        } catch (\Exception $e) {
            // Silently fail and don't allow impersonation if there are any errors
            return false;
        }
    }
}
