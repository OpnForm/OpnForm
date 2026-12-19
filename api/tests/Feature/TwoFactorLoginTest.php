<?php

use App\Http\Controllers\Auth\Traits\ManagesJWT;
use App\Models\OAuthProvider;
use App\Models\User;
use App\Service\Auth\TwoFactorAuthService;
use App\Service\OAuth\OAuthUserDataService;
use Illuminate\Testing\TestResponse;
use Tymon\JWTAuth\Exceptions\JWTException;
use Tymon\JWTAuth\Exceptions\TokenBlacklistedException;
use Tymon\JWTAuth\Facades\JWTAuth;

uses()->group('two-factor', 'feature');

dataset('two-factor login methods', ['password', 'google_one_tap', 'google']);

function startTwoFactorLogin(User $user, string $method): TestResponse
{
    if ($method === 'password') {
        return test()->postJson('/login', ['email' => $user->email, 'password' => 'Abcd@1234']);
    }

    $provider = OAuthProvider::factory()->create(['user_id' => $user->id, 'email' => $user->email]);
    $widget = $method === 'google_one_tap';
    test()->mock(OAuthUserDataService::class)
        ->shouldReceive($widget ? 'extractFromWidget' : 'extractFromRedirect')
        ->once()->andReturn([
            'email' => $user->email,
            'name' => $user->name,
            'provider_user_id' => $provider->provider_user_id,
            'access_token' => 'test-access-token',
        ]);

    if ($widget) {
        return test()->postJson('/oauth/widget-callback/google_one_tap', test()->createWidgetCallbackData());
    }

    $state = test()->postJson('/oauth/connect/google', ['intent' => 'auth'])->assertOk()->json('state');

    return test()->postJson('/oauth/google/callback', ['state' => $state, 'code' => 'test-code']);
}

it('issues a usable JWT immediately when two-factor authentication is disabled', function (string $method): void {
    $user = $this->createUser();
    $jwt = startTwoFactorLogin($user, $method)->assertOk()
        ->assertJsonMissingPath('pending_auth_token')->assertJsonPath('token_type', 'bearer')->json('token');

    $this->app['auth']->forgetGuards();
    $this->app['tymon.jwt']->unsetToken();
    $this->withToken($jwt)->getJson('/user')->assertOk()->assertJsonPath('id', $user->id);
})->with('two-factor login methods');

describe('two-factor sign-in', function (): void {
    beforeEach(function (): void {
        $this->user = $this->createUser();
        $this->user->createTwoFactorAuth();
        $this->user->enableTwoFactorAuth();
    });

    it('requires a valid code and consumes the challenge once', function (string $method): void {
        $pending = startTwoFactorLogin($this->user, $method)->assertUnprocessable()
            ->assertJsonPath('requires_2fa', true)
            ->assertJsonPath('user.id', $this->user->id)
            ->assertJsonMissingPath('token')->json('pending_auth_token');
        $this->assertGuest('api');
        $this->getJson('/user')->assertUnauthorized();

        $auth = app(TwoFactorAuthService::class)->getPendingAuth($pending);
        expect($auth['user_id'])->toBe($this->user->id)
            ->and($auth['method'])->toBe($method === 'password' ? 'password' : 'oauth')
            ->and($auth['context']['provider'] ?? null)->toBe($method === 'password' ? null : $method);

        $this->postJson('/auth/two-factor/verify', ['pending_auth_token' => $pending, 'code' => 'wrong!'])
            ->assertUnprocessable()->assertJsonValidationErrors('code')->assertJsonMissingPath('token');
        $this->assertGuest('api');

        $data = ['pending_auth_token' => $pending, 'code' => $this->user->makeTwoFactorCode()];
        $jwt = $this->postJson('/auth/two-factor/verify', $data)->assertOk()
            ->assertJsonPath('token_type', 'bearer')->json('token');

        $this->app['auth']->forgetGuards();
        $this->app['tymon.jwt']->unsetToken();
        $this->postJson('/auth/two-factor/verify', $data)->assertUnprocessable()
            ->assertJsonValidationErrors('pending_auth_token')->assertJsonMissingPath('token');
        $this->withToken($jwt)->getJson('/user')->assertOk()->assertJsonPath('id', $this->user->id);
    })->with('two-factor login methods');

    it('rejects expired challenges', function (string $method): void {
        $pending = startTwoFactorLogin($this->user, $method)->assertUnprocessable()->json('pending_auth_token');
        $this->travel(11)->minutes();

        $this->postJson('/auth/two-factor/verify', [
            'pending_auth_token' => $pending,
            'code' => $this->user->makeTwoFactorCode(),
        ])->assertUnprocessable()->assertJsonValidationErrors('pending_auth_token')->assertJsonMissingPath('token');
    })->with('two-factor login methods');

    it('rejects blocked accounts before creating a challenge', function (string $method): void {
        $this->user->update(['blocked_at' => now()]);
        startTwoFactorLogin($this->user, $method)->assertForbidden()
            ->assertJsonMissingPath('token')->assertJsonMissingPath('pending_auth_token');
        $this->assertGuest('api');
    })->with('two-factor login methods');

    it('discards the challenge if the account is blocked during sign-in', function (string $method): void {
        $pending = startTwoFactorLogin($this->user, $method)->assertUnprocessable()->json('pending_auth_token');
        $this->user->update(['blocked_at' => now()]);

        $this->postJson('/auth/two-factor/verify', [
            'pending_auth_token' => $pending,
            'code' => $this->user->makeTwoFactorCode(),
        ])->assertForbidden()->assertJsonMissingPath('token');
        $this->assertGuest('api');
        expect(app(TwoFactorAuthService::class)->getPendingAuth($pending))->toBeNull();
    })->with('two-factor login methods');

    it('leaves an existing session intact during an OAuth challenge', function (string $method): void {
        $other = $this->createUser();
        $jwt = $this->postJson('/login', ['email' => $other->email, 'password' => 'Abcd@1234'])->assertOk()->json('token');
        $this->app['auth']->forgetGuards();
        $this->app['tymon.jwt']->unsetToken();
        $this->withToken($jwt);

        $pending = startTwoFactorLogin($this->user, $method)->assertUnprocessable()
            ->assertJsonMissingPath('token')->json('pending_auth_token');
        $this->postJson('/auth/two-factor/verify', [
            'pending_auth_token' => $pending,
            'code' => $this->user->makeTwoFactorCode(),
        ])->assertBadRequest()->assertJsonMissingPath('token');

        $this->app['auth']->forgetGuards();
        $this->app['tymon.jwt']->unsetToken();
        $this->getJson('/user')->assertOk()->assertJsonPath('id', $other->id);
    })->with(['google_one_tap', 'google']);

    it('treats an invalid bearer as a guest without skipping 2FA', function (string $method): void {
        $this->withToken('invalid.bearer.token');
        startTwoFactorLogin($this->user, $method)->assertUnprocessable()
            ->assertJsonPath('requires_2fa', true)->assertJsonMissingPath('token');
        $this->assertGuest('api');
    })->with('two-factor login methods');

    it('revokes the password attempt JWT and issues one remembered JWT after verification', function (): void {
        $this->freezeTime();

        // Record the actual signed tokens without replacing the guard or its blacklist.
        $tokens = [];
        $signer = app('tymon.jwt.provider.jwt');
        $recorder = Mockery::mock($signer);
        $recorder->shouldReceive('encode')->andReturnUsing(function ($claims) use ($signer, &$tokens): string {
            return $tokens[] = $signer->encode($claims);
        });
        $this->app->instance('tymon.jwt.provider.jwt', $recorder);

        $pending = $this->postJson('/login', [
            'email' => $this->user->email,
            'password' => 'Abcd@1234',
            'remember' => true,
        ])->assertUnprocessable()->assertJsonMissingPath('token')->json('pending_auth_token');
        expect($tokens)->toHaveCount(1);
        expect(fn (): \Tymon\JWTAuth\Payload => JWTAuth::setToken($tokens[0])->getPayload())->toThrow(TokenBlacklistedException::class);

        auth('api')->setTTL(config('jwt.ttl'));
        $jwt = $this->postJson('/auth/two-factor/verify', [
            'pending_auth_token' => $pending,
            'code' => $this->user->getRecoveryCodes()->first()['code'],
        ])->assertOk()->json('token');
        $payload = JWTAuth::setToken($jwt)->getPayload();
        expect($tokens)->toHaveCount(2)
            ->and($tokens[1])->toBe($jwt)
            ->and($payload['exp'] - $payload['iat'])->toBe(config('jwt.remember_ttl') * 60);
    });

    it('still refuses a blocked password login when JWT blacklisting is disabled', function (): void {
        app('tymon.jwt.manager')->setBlacklistEnabled(false);
        $this->user->update(['blocked_at' => now()]);

        startTwoFactorLogin($this->user, 'password')->assertForbidden()
            ->assertJsonMissingPath('token')->assertJsonMissingPath('pending_auth_token');
        $this->assertGuest('api');
        expect(auth('api')->getToken())->toBeNull();
    });

    it('still refuses a blocked login if the revocation store is unavailable', function (): void {
        $storage = Mockery::mock(\Tymon\JWTAuth\Contracts\Providers\Storage::class);
        $storage->shouldReceive('get')->andReturnNull();
        $storage->shouldReceive('add')->once()->andThrow(new RuntimeException('Cache offline'));
        $this->app->instance('tymon.jwt.provider.storage', $storage);
        $this->user->update(['blocked_at' => now()]);

        startTwoFactorLogin($this->user, 'password')->assertForbidden()
            ->assertJsonMissingPath('token')->assertJsonMissingPath('pending_auth_token');
        $this->assertGuest('api');
        expect(auth('api')->getToken())->toBeNull();
    });

    it('surfaces password JWT invalidation failures', function (): void {
        app('tymon.jwt.manager')->setBlacklistEnabled(false);

        startTwoFactorLogin($this->user, 'password')->assertInternalServerError()
            ->assertJsonPath('exception', JWTException::class)
            ->assertJsonMissingPath('pending_auth_token')->assertJsonMissingPath('token');
    });

    it('keeps the challenge user minimal when a callback supplies a full user for successful logins', function (): void {
        $callback = new class () {
            use ManagesJWT {
                sendLoginResponse as public;
            }
        };

        $response = $callback->sendLoginResponse($this->user, ['method' => 'oidc'], [
            'user' => $this->user,
            'redirect_url' => '/home',
        ]);
        TestResponse::fromBaseResponse($response)->assertUnprocessable()
            ->assertJsonPath('user', $this->user->only(['id', 'name', 'email']))
            ->assertJsonPath('redirect_url', '/home')->assertJsonMissingPath('token');
    });
});
