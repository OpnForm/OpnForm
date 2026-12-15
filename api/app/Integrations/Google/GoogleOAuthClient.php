<?php

namespace App\Integrations\Google;

use App\Integrations\OAuth\OAuthProviderService;
use App\Models\OAuthProvider;
use Google\Client;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Carbon;

class GoogleOAuthClient
{
    private const int EXPIRY_MARGIN = 30;

    private readonly Client $client;
    private bool $refreshed = false;

    public function __construct(private ?OAuthProvider $provider)
    {
        $this->client = app(Client::class);
        $this->client->setClientId(config('services.google.client_id'));
        $this->client->setClientSecret(config('services.google.client_secret'));
    }

    public function getClient(): Client
    {
        if ($this->provider?->provider !== OAuthProviderService::Google) {
            throw new GoogleAuthenticationException(true);
        }

        // Older links have no reliable expiry. Profile edits also change updated_at.
        if (!$this->hasUsableToken()) {
            $this->refreshToken();
        }

        // Keep renewal under our control, including persistence of rotated credentials.
        $this->client->setAccessToken([
            'access_token' => $this->provider->access_token,
            'created' => time(),
            'expires_in' => $this->provider->token_expires_at->timestamp - now()->timestamp,
        ]);

        return $this->client;
    }

    private function hasUsableToken(): bool
    {
        return filled($this->provider->access_token)
            && $this->provider->token_expires_at?->gt(now()->addSeconds(self::EXPIRY_MARGIN));
    }

    public function refreshToken(): static
    {
        if ($this->provider?->provider !== OAuthProviderService::Google) {
            throw new GoogleAuthenticationException(true);
        }

        $failure = null;
        try {
            $attributes = $this->requestNewCredentials();
            // Never replace credentials saved by a reconnect or a different worker.
            OAuthProvider::whereKey($this->provider->id)
                ->where('refresh_token', $this->provider->refresh_token)
                ->where('access_token', $this->provider->access_token)
                ->update($attributes);
        } catch (GoogleAuthenticationException $error) {
            $failure = $error;
        }

        // Re-read on either outcome. A reconnect can invalidate an in-flight grant,
        // and a disconnect can remove the account even after a successful renewal.
        $current = $this->provider->fresh();
        if (!$current || $current->user_id !== $this->provider->user_id
            || $current->provider !== $this->provider->provider
            || $current->provider_user_id !== $this->provider->provider_user_id) {
            throw new GoogleAuthenticationException(true);
        }
        if ($failure && $current->access_token === $this->provider->access_token) {
            throw $failure;
        }
        $this->provider = $current;
        if (!$this->hasUsableToken()) {
            throw $failure ?? new GoogleAuthenticationException(false);
        }
        $this->refreshed = true;

        return $this;
    }

    private function requestNewCredentials(): array
    {
        if (blank($this->provider->refresh_token)) {
            throw new GoogleAuthenticationException(true);
        }

        try {
            // The SDK ignores HTTP status by default and can retain the old token on failure.
            $oauth = clone $this->client;
            $oauth->setHttpClient(new HttpClient([
                'http_errors' => true,
                'timeout' => 15,
            ] + $this->client->getHttpClient()->getConfig()));
            $token = $oauth->fetchAccessTokenWithRefreshToken($this->provider->refresh_token);
        } catch (RequestException $e) {
            $response = $e->getResponse();
            $error = json_decode((string) $response?->getBody(), true)['error'] ?? null;

            throw new GoogleAuthenticationException(
                $error === 'invalid_grant'
                || ($response?->getStatusCode() === 401 && ($error === null || $error === 'unauthorized'))
            );
        } catch (\Exception | \TypeError) {
            throw new GoogleAuthenticationException(false);
        }

        if (isset($token['error'])) {
            throw new GoogleAuthenticationException($token['error'] === 'invalid_grant');
        }

        $lifetime = filter_var($token['expires_in'] ?? null, FILTER_VALIDATE_INT);
        if (!is_string($token['access_token'] ?? null) || blank($token['access_token']) || $lifetime <= self::EXPIRY_MARGIN) {
            throw new GoogleAuthenticationException(false);
        }

        $expiresAt = Carbon::createFromTimestamp($token['created'] ?? time(), now()->timezone)->addSeconds($lifetime);
        if ($expiresAt->lte(now()->addSeconds(self::EXPIRY_MARGIN))) {
            throw new GoogleAuthenticationException(false);
        }

        $attributes = ['access_token' => $token['access_token'], 'token_expires_at' => $expiresAt];
        if (is_string($token['refresh_token'] ?? null) && filled($token['refresh_token'])
            && $token['refresh_token'] !== $this->provider->refresh_token) {
            $attributes['refresh_token'] = $token['refresh_token'];
        }

        return $attributes;
    }

    public function wasRefreshed(): bool
    {
        return $this->refreshed;
    }

    public function getAccessTokenString(): string
    {
        return $this->getClient()->getAccessToken()['access_token'];
    }
}
