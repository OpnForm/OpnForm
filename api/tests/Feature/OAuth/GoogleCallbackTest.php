<?php

use App\Integrations\OAuth\OAuthProviderService;
use App\Models\OAuthProvider;
use App\Service\OAuth\OAuthContextService;
use App\Service\OAuth\OAuthUserDataService;

beforeEach(function (): void {
    $this->userData = $this->mock(OAuthUserDataService::class);
    $this->state = app(OAuthContextService::class)->storeContext(['provider' => 'google', 'intent' => 'auth']);
});

it('consumes an unsuccessful Google callback without exchanging a code', function (array $params, string $reason): void {
    $this->userData->shouldNotReceive('extractFromRedirect');

    $this->postJson('/oauth/google/callback', ['state' => $this->state, ...$params])
        ->assertBadRequest()
        ->assertExactJson(['error' => $reason]);
    $this->assertOAuthContextCleared($this->state);
    $this->postJson('/oauth/google/callback', ['state' => $this->state, 'code' => 'later'])
        ->assertStatus(419);
})->with([
    'denied' => [['error' => 'access_denied'], 'oauth_access_denied'],
    'denied with code' => [['error' => 'access_denied', 'code' => 'ignored'], 'oauth_access_denied'],
    'other provider error' => [['error' => 'server_error', 'code' => 'ignored'], 'oauth_incomplete'],
    'missing code' => [[], 'oauth_incomplete'],
    'blank code' => [['code' => '   '], 'oauth_incomplete'],
    'multiple codes' => [['code' => ['a', 'b']], 'oauth_incomplete'],
    'numeric code' => [['code' => 123], 'oauth_incomplete'],
]);

it('checks Google state before interpreting the callback', function (): void {
    $this->userData->shouldNotReceive('extractFromRedirect');
    $this->postJson('/oauth/google/callback', ['error' => 'access_denied'])->assertStatus(419);
    $this->postJson('/oauth/google/callback', ['state' => [$this->state]])->assertStatus(419);
    $this->travel(6)->minutes();
    $this->postJson('/oauth/google/callback', ['state' => $this->state, 'error' => 'access_denied'])
        ->assertStatus(419);
});

it('signs in with a fresh Google state after a refusal and rejects replay', function (): void {
    $user = $this->createUser();
    $provider = OAuthProvider::factory()->create(['user_id' => $user->id, 'email' => $user->email]);
    $this->userData->shouldReceive('extractFromRedirect')->once()->with(OAuthProviderService::Google)
        ->andReturn([
            'email' => $user->email,
            'name' => $user->name,
            'provider_user_id' => $provider->provider_user_id,
            'access_token' => 'test-token',
        ]);

    $this->postJson('/oauth/google/callback', ['state' => $this->state, 'error' => 'access_denied'])
        ->assertBadRequest();
    $state = $this->postJson('/oauth/connect/google', ['intent' => 'auth'])->assertOk()->json('state');
    $params = ['state' => $state, 'code' => 'opaque-code'];
    $this->postJson('/oauth/google/callback', $params)->assertOk()->assertJsonStructure(['token']);
    $this->assertOAuthContextCleared($state);
    $this->postJson('/oauth/google/callback', $params)->assertStatus(419);
});
