<?php

use App\Enterprise\Oidc\Models\IdentityConnection;
use App\Enterprise\Oidc\Models\UserIdentity;
use App\Enterprise\Oidc\OidcLinkService;
use App\Notifications\OidcAccountLinked;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Tests\TestHelpers;

uses(TestHelpers::class);
uses()->group('oidc', 'feature');

afterEach(function (): void {
    Cache::flush();
});

describe('OidcLinkController', function (): void {
    it('completes an account link after the one-time password login allowed by forced OIDC', function (): void {
        $connection = IdentityConnection::factory()->create([
            'enabled' => true,
            'domain_verified_at' => now(),
            'type' => IdentityConnection::TYPE_OIDC,
        ]);
        $user = $this->createUser();
        $linkToken = app(OidcLinkService::class)->createLinkToken(
            connectionId: $connection->id,
            subject: 'existing-account-subject',
            email: $user->email,
            claims: ['email' => $user->email],
        );
        config(['oidc.force_login' => true]);

        $loginResponse = $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'Abcd@1234',
            'oidc_link_token' => $linkToken,
        ])->assertSuccessful();

        $this->withToken($loginResponse->json('token'))
            ->postJson('/auth/oidc/link', [
                'link_token' => $linkToken,
            ])
            ->assertSuccessful()
            ->assertJson(['linked' => true]);

        $this->assertDatabaseHas('user_identities', [
            'user_id' => $user->id,
            'connection_id' => $connection->id,
            'subject' => 'existing-account-subject',
            'email' => $user->email,
        ]);

        config(['oidc.force_login' => false]);
    });

    it('links an existing account once and notifies the account owner', function (): void {
        Notification::fake();
        $user = $this->actingAsUser();
        $connection = IdentityConnection::factory()->create(['domain_verified_at' => now()]);

        $linkToken = app(OidcLinkService::class)->createLinkToken(
            connectionId: $connection->id,
            subject: 'sub-123',
            email: $user->email,
            claims: ['email' => $user->email]
        );

        $response = $this->postJson('/auth/oidc/link', [
            'link_token' => $linkToken,
        ]);

        $response->assertSuccessful();
        $response->assertJson([
            'linked' => true,
        ]);

        $this->assertDatabaseHas('user_identities', [
            'user_id' => $user->id,
            'connection_id' => $connection->id,
            'subject' => 'sub-123',
            'email' => $user->email,
        ]);
        Notification::assertSentTo($user, OidcAccountLinked::class, function (OidcAccountLinked $notification, array $channels) use ($connection, $user): bool {
            $mail = $notification->toMail($user);

            return $channels === ['mail'] && str_contains(implode(' ', $mail->introLines), $connection->domain);
        });

        $this->postJson('/auth/oidc/link', ['link_token' => $linkToken])->assertStatus(410);
        $anotherToken = app(OidcLinkService::class)->createLinkToken($connection->id, 'sub-123', $user->email, []);
        $this->postJson('/auth/oidc/link', ['link_token' => $anotherToken])->assertOk();
        Notification::assertCount(1);
    });

    it('reports a synchronous mail failure without failing the committed link', function (): void {
        config(['queue.default' => 'sync', 'mail.default' => 'array']);
        $user = $this->actingAsUser();
        $connection = IdentityConnection::factory()->create(['domain_verified_at' => now()]);
        $token = app(OidcLinkService::class)->createLinkToken($connection->id, 'notify-failure', $user->email, []);
        Exceptions::fake();
        $failure = new RuntimeException('Mail transport unavailable');
        Event::listen(MessageSending::class, function () use ($failure): void {
            throw $failure;
        });

        $response = $this->postJson('/auth/oidc/link', ['link_token' => $token]);

        $this->assertDatabaseHas('user_identities', ['connection_id' => $connection->id, 'user_id' => $user->id]);
        expect(app(OidcLinkService::class)->getLinkToken($token))->toBeNull();
        $response->assertOk()->assertJsonPath('linked', true);
        Exceptions::assertReported(fn (RuntimeException $error): bool => $error === $failure);
    });

    it('refuses to link if verification is lost or the connection is removed', function (bool $deleted): void {
        Notification::fake();
        $user = $this->actingAsUser();
        $connection = IdentityConnection::factory()->create(['domain_verified_at' => now()]);
        $token = app(OidcLinkService::class)->createLinkToken($connection->id, 'pending', $user->email, []);

        if ($deleted) {
            $connection->delete();
        } else {
            $connection->update(['domain_verified_at' => null]);
        }

        $this->postJson('/auth/oidc/link', ['link_token' => $token])
            ->assertForbidden()
            ->assertJsonPath('error', 'oidc_domain_verification_required');
        $this->assertDatabaseMissing('user_identities', ['connection_id' => $connection->id]);
        Notification::assertNothingSent();
    })->with([false, true]);

    it('rejects expired or unknown tokens', function (): void {
        $this->actingAsUser();

        $response = $this->postJson('/auth/oidc/link', [
            'link_token' => 'missing-token',
        ]);

        $response->assertStatus(410);
        $response->assertJson([
            'error' => 'oidc_link_expired',
        ]);
    });

    it('rejects when the token email does not match the logged in user', function (): void {
        $user = $this->actingAsUser();
        $connection = IdentityConnection::factory()->create(['domain_verified_at' => now()]);

        $linkToken = app(OidcLinkService::class)->createLinkToken(
            connectionId: $connection->id,
            subject: 'sub-456',
            email: 'other@example.com',
            claims: ['email' => 'other@example.com']
        );

        $response = $this->postJson('/auth/oidc/link', [
            'link_token' => $linkToken,
        ]);

        $response->assertStatus(403);
        $response->assertJson([
            'error' => 'oidc_link_email_mismatch',
        ]);
    });

    it('rejects when the subject is already linked to another user', function (): void {
        $user = $this->actingAsUser();
        $otherUser = $this->createUser();
        $connection = IdentityConnection::factory()->create(['domain_verified_at' => now()]);

        UserIdentity::factory()->create([
            'user_id' => $otherUser->id,
            'connection_id' => $connection->id,
            'subject' => 'sub-789',
            'email' => $otherUser->email,
        ]);

        $linkToken = app(OidcLinkService::class)->createLinkToken(
            connectionId: $connection->id,
            subject: 'sub-789',
            email: $user->email,
            claims: ['email' => $user->email]
        );

        $response = $this->postJson('/auth/oidc/link', [
            'link_token' => $linkToken,
        ]);

        $response->assertStatus(409);
        $response->assertJson([
            'error' => 'oidc_link_already_linked',
        ]);
    });
});
