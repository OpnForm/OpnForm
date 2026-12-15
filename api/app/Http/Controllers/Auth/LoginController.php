<?php

namespace App\Http\Controllers\Auth;

use App\Enterprise\Oidc\OidcLinkService;
use App\Exceptions\VerifyEmailException;
use App\Http\Controllers\Auth\Traits\ManagesJWT;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\JsonResponse;

class LoginController extends Controller
{
    use AuthenticatesUsers;
    use ManagesJWT {
        ManagesJWT::sendLoginResponse as traitSendLoginResponse;
    }

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(private readonly OidcLinkService $oidcLinkService)
    {
        $this->middleware('guest')->except('logout');
    }

    /**
     * Attempt to log the user into the application.
     *
     * @return bool
     */
    protected function attemptLogin(Request $request): bool
    {
        // Block password-based login if OIDC force_login is enabled
        if (config('oidc.force_login', false)) {
            $hasOidcConnection = \App\Enterprise\Oidc\Models\IdentityConnection::enabled()
                ->where('type', \App\Enterprise\Oidc\Models\IdentityConnection::TYPE_OIDC)
                ->exists();

            if ($hasOidcConnection && ! $this->canUsePasswordLoginToLinkOidcAccount($request)) {
                throw ValidationException::withMessages([
                    $this->username() => [trans('auth.password_disabled')],
                ]);
            }
        }

        // Only set custom TTL if remember me is checked
        $guard = jwt_guard();

        if ($request->remember) {
            // Use the extended TTL from config for "Remember me"
            $guard->setTTL(config('jwt.remember_ttl'));
        }

        $token = $guard->attempt($this->credentials($request));

        if (! $token) {
            return false;
        }

        $user = $guard->user();
        if ($user instanceof MustVerifyEmail && ! $user->hasVerifiedEmail()) {
            return false;
        }

        // Blocked check is now handled in sendLoginResponseWithTwoFactorCheck
        $guard->setToken($token);

        return true;
    }

    /**
     * A valid, email-bound link token permits one password sign-in so an
     * existing account can be securely linked to its OIDC identity. The token
     * is still consumed by OidcLinkController after authentication succeeds.
     */
    protected function canUsePasswordLoginToLinkOidcAccount(Request $request): bool
    {
        $linkToken = (string) $request->input('oidc_link_token');
        if ($linkToken === '') {
            return false;
        }

        $payload = $this->oidcLinkService->getLinkToken($linkToken);
        $tokenEmail = $payload['email'] ?? null;
        if (! is_string($tokenEmail)) {
            return false;
        }

        return hash_equals(
            strtolower($tokenEmail),
            strtolower((string) $request->input($this->username()))
        );
    }

    /**
     * Get the needed authorization credentials from the request.
     *
     * @return array
     */
    protected function credentials(Request $request): array
    {
        return [
            $this->username() => strtolower($request->input($this->username())),
            'password' => $request->password,
        ];
    }

    /**
     * Send the response after the user was authenticated.
     * Override to use centralized logic that handles 2FA and blocked user checks.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    protected function sendLoginResponse(Request $request): JsonResponse
    {
        $this->clearLoginAttempts($request);

        $user = $this->guard()->user();

        // traitSendLoginResponse() automatically handles 2FA check and blocked user check
        return $this->traitSendLoginResponse($user, [
            'method' => 'password',
            'remember' => $request->remember ?? false,
        ]);
    }

    /**
     * Get the failed login response instance.
     *
     * @return never
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    protected function sendFailedLoginResponse(Request $request): never
    {
        $user = $this->guard()->user();
        if ($user instanceof MustVerifyEmail && ! $user->hasVerifiedEmail()) {
            throw VerifyEmailException::forUser($user);
        }

        $user = \App\Models\User::where($this->username(), strtolower($request->input($this->username())))->first();

        if ($user && $user->is_blocked) {
            throw ValidationException::withMessages([
                $this->username() => [trans('auth.blocked')],
            ]);
        }

        throw ValidationException::withMessages([
            $this->username() => [trans('auth.failed')],
        ]);
    }

    /**
     * Customize throttling to be per-credential (email) instead of IP-based, to avoid X-Forwarded-For spoofing bypasses.
     */
    protected function throttleKey(Request $request): string
    {
        $email = strtolower((string) $request->input($this->username()));
        return 'login:' . sha1($email !== '' ? $email : 'unknown');
    }

    /**
     * Log the user out of the application.
     *
     * @return JsonResponse
     */
    public function logout(Request $request): JsonResponse
    {
        $this->guard()->logout();

        return response()->json(['message' => 'Successfully logged out']);
    }
}
