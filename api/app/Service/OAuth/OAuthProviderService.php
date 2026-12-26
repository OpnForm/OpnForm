<?php

namespace App\Service\OAuth;

use App\Integrations\OAuth\OAuthProviderService as OAuthProviderServiceEnum;
use App\Models\OAuthProvider;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;

class OAuthProviderService
{
    /**
     * @param array<string, mixed> $userData
     */
    public function createOrUpdateProvider(
        User $user,
        OAuthProviderServiceEnum $providerService,
        array $userData,
        bool $isLogin = false,
    ): OAuthProvider {
        $provider = $providerService->getDatabaseProvider();
        $providerUserId = $userData['provider_user_id'];

        // Check if this OAuth provider account is already linked to a different user
        $existingProvider = OAuthProvider::where('provider', $provider)
            ->where('provider_user_id', $providerUserId)
            ->where('user_id', '!=', $user->id)
            ->first();

        if ($existingProvider) {
            throw new HttpResponseException(
                response()->json([
                    'message' => 'This ' . ucfirst($providerService->value) . ' account is already connected to another user.',
                    'error' => 'oauth_provider_already_linked'
                ], 409)
            );
        }

        $attributes = [
            'access_token' => $userData['access_token'],
            'name' => $userData['name'],
            'email' => $userData['email'] ?? null,
            'scopes' => $userData['scopes'] ?? [],
        ];
        if ($provider === OAuthProviderServiceEnum::Google->value) {
            $lifetime = filter_var($userData['expires_in'] ?? null, FILTER_VALIDATE_INT);
            $attributes['token_expires_at'] = $lifetime > 0 ? now()->addSeconds($lifetime) : null;
        }
        if (is_string($userData['refresh_token'] ?? null) && filled($userData['refresh_token'])) {
            $attributes['refresh_token'] = $userData['refresh_token'];
        }

        $identity = [
            'user_id' => $user->id,
            'provider' => $provider,
            'provider_user_id' => $providerUserId,
        ];

        // Google sign-in and One Tap share the integration row but do not grant Sheets or Forms access.
        if ($isLogin && $provider === OAuthProviderServiceEnum::Google->value) {
            $link = OAuthProvider::firstOrCreate($identity, $attributes);
            $link->update(['name' => $attributes['name'], 'email' => $attributes['email']]);

            return $link;
        }

        return OAuthProvider::updateOrCreate($identity, $attributes);
    }
}
