<?php

namespace App\Http\Controllers\Auth\Traits;

use App\Models\User;
use App\Service\Auth\TwoFactorAuthService;
use Illuminate\Http\JsonResponse;
use Tymon\JWTAuth\JWTGuard;

trait ManagesJWT
{
    /**
     * Send the response after the user was authenticated.
     * Automatically handles blocked user check and 2FA verification.
     *
     * @param User $user The authenticated user
     * @param array $context Additional context (method, remember, etc.) for 2FA
     * @param array $additionalData Additional data to include in response
     * @param JWTGuard|null $attemptGuard Only the password attempt has already issued a JWT.
     */
    protected function sendLoginResponse(
        User $user,
        array $context = [],
        array $additionalData = [],
        ?JWTGuard $attemptGuard = null
    ): JsonResponse {
        // Check if user is blocked
        if ($user->is_blocked) {
            try {
                $attemptGuard?->logout();
            } catch (\Exception $error) {
                // Even when revocation is unavailable, discard the attempt and deny access.
                $attemptGuard->forgetUser();
                // JWTGuard forwards this call to its underlying JWT instance.
                $clearToken = [$attemptGuard, 'unsetToken'];
                $clearToken();
                report($error);
            }

            throw new \Symfony\Component\HttpKernel\Exception\HttpException(
                403,
                trans('auth.blocked')
            );
        }

        // Check if 2FA is required
        $twoFactorService = app(TwoFactorAuthService::class);

        if ($twoFactorService->requiresVerification($user)) {
            // Never invalidate a bearer supplied by the caller of an OAuth callback.
            $attemptGuard?->logout();

            $pendingToken = $twoFactorService->storePendingAuth($user, $context);

            // A callback's success payload must not replace the minimal challenge user.
            return response()->json([
                'requires_2fa' => true,
                'pending_auth_token' => $pendingToken,
                'user' => $user->only(['id', 'name', 'email']),
            ] + $additionalData, 422);
        }

        // No 2FA required, issue token normally
        $guard = jwt_guard();
        $token = $guard->login($user);

        return response()->json(array_merge([
            'token' => $token,
            'token_type' => 'bearer',
            'expires_in' => config('jwt.ttl') * 60,
            'new_user' => $user->new_user ?? false,
        ], $additionalData));
    }
}
