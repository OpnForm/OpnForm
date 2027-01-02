<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Auth\Traits\ManagesJWT;
use App\Http\Controllers\Controller;
use App\Service\Auth\TwoFactorAuthService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\JsonResponse;

class TwoFactorVerificationController extends Controller
{
    use ManagesJWT;

    public function __construct(
        private readonly TwoFactorAuthService $twoFactorService
    ) {
        $this->middleware('throttle:30,1')->only('verify');
    }

    /**
     * Verify 2FA code during login and complete authentication.
     */
    public function verify(Request $request): JsonResponse
    {
        $request->validate([
            'pending_auth_token' => ['required', 'string', 'size:64', 'regex:/^[a-zA-Z0-9]+$/'],
            'code' => 'required|string|min:6|max:8', // Supports both TOTP (6) and recovery codes (8)
        ]);

        // Rate limiting - use pending_auth_token to limit per-session, with IP as fallback
        $key = '2fa_verify:' . ($request->pending_auth_token ? sha1($request->pending_auth_token) : $request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            throw ValidationException::withMessages([
                'code' => [trans('auth.verification_throttle', ['seconds' => $seconds])],
            ]);
        }

        RateLimiter::hit($key, 60); // 5 attempts per minute

        return Cache::lock('2fa_verify_lock:' . hash('sha256', $request->pending_auth_token), 15)
            ->block(5, function () use ($request): JsonResponse {
                // Get pending auth data
                $pendingAuth = $this->twoFactorService->getPendingAuth($request->pending_auth_token);

                if (!$pendingAuth) {
                    throw ValidationException::withMessages([
                        'pending_auth_token' => [trans('auth.verification_expired')],
                    ]);
                }

                // Get user
                $user = \App\Models\User::find($pendingAuth['user_id']);

                if (!$user || ($pendingAuth['auth_version'] ?? null) !== $user->auth_version) {
                    throw ValidationException::withMessages([
                        'pending_auth_token' => ['User not found. Please log in again.'],
                    ]);
                }

                if ($user->is_blocked) {
                    $this->twoFactorService->clearPendingAuth($request->pending_auth_token);
                    abort(403, trans('auth.blocked'));
                }

                // Verify code (TOTP or recovery code - validateTwoFactorCode handles both automatically)
                if (!$user->validateTwoFactorCode($request->code)) {
                    throw ValidationException::withMessages([
                        'code' => [trans('auth.verification_invalid')],
                    ]);
                }

                // Issue JWT token
                $guard = jwt_guard();
                if ($pendingAuth['remember'] ?? false) {
                    $guard->setTTL(config('jwt.remember_ttl'));
                }

                $token = $guard->login($user);
                $expiration = $guard->getPayload()->get('exp');

                $this->twoFactorService->clearPendingAuth($request->pending_auth_token);

                return response()->json([
                    'token' => $token,
                    'token_type' => 'bearer',
                    'expires_in' => $expiration - time(),
                    'user' => $user,
                ]);
            });
    }
}
