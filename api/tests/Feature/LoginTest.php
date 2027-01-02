<?php

use App\Models\User;
use App\Enterprise\Oidc\Models\IdentityConnection;
use App\Enterprise\Oidc\OidcLinkService;

it('can login to Forms', function (): void {
    $user = User::factory()->create();

    $this->postJson('/login', [
        'email' => $user->email,
        'password' => 'Abcd@1234',
    ])
        ->assertSuccessful()
        ->assertJsonStructure(['token', 'expires_in'])
        ->assertJson(['token_type' => 'bearer']);
});

it('returns the login validation message in the requested language', function (): void {
    $credentials = [
        'email' => User::factory()->create()->email,
        'password' => 'WrongPassword1234',
    ];

    $this->postJson('/login', $credentials, ['Accept-Language' => 'fr'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email' => 'Adresse e-mail ou mot de passe incorrect.']);

    $this->postJson('/login', $credentials, ['Accept-Language' => 'en'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email' => 'These credentials do not match our records.']);
});

it('can fetch current user', function (): void {
    $this->actingAs(User::factory()->create())
        ->getJson('/user')
        ->assertSuccessful()
        ->assertJsonStructure(['id', 'name', 'email']);
});

it('can log out', function (): void {
    $this->postJson('/login', [
        'email' => User::factory()->create()->email,
        'password' => 'Abcd@1234',
    ])->assertSuccessful();

    $this->assertAuthenticated();
    $this->postJson('/logout')
        ->assertSuccessful();

    $this->assertGuest();
    $this->getJson('/user')
        ->assertStatus(401);
});

it('cannot login if user is blocked', function (): void {
    $user = User::factory()->create([
        'blocked_at' => now(),
    ]);

    $this->postJson('/login', [
        'email' => $user->email,
        'password' => 'Abcd@1234',
    ])
        ->assertStatus(403)
        ->assertJson(['message' => 'Your account has been blocked. Please contact support.']);

    $this->assertGuest();
});

it('blocks password login when OIDC force_login is enabled', function (): void {
    // Create an OIDC connection
    IdentityConnection::factory()->create([
        'enabled' => true,
        'domain_verified_at' => now(),
        'type' => IdentityConnection::TYPE_OIDC,
    ]);

    // Enable force_login
    config(['oidc.force_login' => true]);

    $user = User::factory()->create();

    $this->postJson('/login', [
        'email' => $user->email,
        'password' => 'Abcd@1234',
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email' => 'Password-based login is disabled. Please use OIDC authentication.']);

    $this->assertGuest();

    // Restore config
    config(['oidc.force_login' => false]);
});

it('allows an existing account to sign in with a valid OIDC link token when force login is enabled', function (): void {
    $connection = IdentityConnection::factory()->create([
        'enabled' => true,
        'domain_verified_at' => now(),
        'type' => IdentityConnection::TYPE_OIDC,
    ]);
    config(['oidc.force_login' => true]);

    $user = User::factory()->create();
    $linkToken = app(OidcLinkService::class)->createLinkToken(
        connectionId: $connection->id,
        subject: 'existing-account-subject',
        email: $user->email,
        claims: ['email' => $user->email],
    );

    $this->postJson('/login', [
        'email' => $user->email,
        'password' => 'Abcd@1234',
        'oidc_link_token' => $linkToken,
    ])->assertSuccessful();

    config(['oidc.force_login' => false]);
});

it('does not allow a link token for a different account to bypass forced OIDC login', function (): void {
    $connection = IdentityConnection::factory()->create([
        'enabled' => true,
        'domain_verified_at' => now(),
        'type' => IdentityConnection::TYPE_OIDC,
    ]);
    config(['oidc.force_login' => true]);

    $user = User::factory()->create();
    $linkToken = app(OidcLinkService::class)->createLinkToken(
        connectionId: $connection->id,
        subject: 'different-account-subject',
        email: 'other@example.com',
        claims: ['email' => 'other@example.com'],
    );

    $this->postJson('/login', [
        'email' => $user->email,
        'password' => 'Abcd@1234',
        'oidc_link_token' => $linkToken,
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email' => 'Password-based login is disabled. Please use OIDC authentication.']);

    config(['oidc.force_login' => false]);
});

it('requires a still verified connection for the forced login linking exception', function (): void {
    config(['oidc.force_login' => true]);
    IdentityConnection::factory()->create(['domain_verified_at' => now()]);
    $connection = IdentityConnection::factory()->create(['domain_verified_at' => now()]);
    $user = User::factory()->create();
    $token = app(OidcLinkService::class)->createLinkToken($connection->id, 'existing-subject', $user->email, []);
    $connection->update(['domain_verified_at' => null]);

    $this->postJson('/login', [
        'email' => $user->email,
        'password' => 'Abcd@1234',
        'oidc_link_token' => $token,
    ])->assertUnprocessable()->assertJsonValidationErrors(['email' => trans('auth.password_disabled')]);
});

it('allows password login when forced OIDC has no routable connections', function (bool $pending): void {
    if ($pending) {
        IdentityConnection::factory()->create(['domain_verified_at' => null]);
    }
    config(['oidc.force_login' => true]);

    $user = User::factory()->create();

    $this->postJson('/login', [
        'email' => $user->email,
        'password' => 'Abcd@1234',
    ])
        ->assertSuccessful();

    // Restore config
    config(['oidc.force_login' => false]);
})->with([false, true]);
