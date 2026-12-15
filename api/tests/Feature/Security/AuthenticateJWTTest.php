<?php

use App\Http\Middleware\AuthenticateJWT;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tymon\JWTAuth\Facades\JWTAuth;
use Tymon\JWTAuth\Payload;

function createJwtMiddlewareRequest(string $userAgent = 'Different Browser'): Request
{
    return Request::create('/api/open/forms', 'GET', [], [], [], [
        'HTTP_USER_AGENT' => $userAgent,
        'HTTP_AUTHORIZATION' => 'Bearer fake-token',
    ]);
}

function mockJwtPayloadWithUserAgent(string $userAgent): Payload
{
    $user = \App\Models\User::factory()->create();
    $payload = Mockery::mock(Payload::class);
    $payload->shouldReceive('get')->with('sub')->andReturn($user->id);
    $payload->shouldReceive('get')->with('auth_version')->andReturn($user->auth_version);
    $payload->shouldReceive('get')->with('impersonating')->andReturn(false);
    $payload->shouldReceive('get')->with('ua')->andReturn(Hash::make($userAgent));

    JWTAuth::shouldReceive('parseToken->getPayload')->andReturn($payload);

    return $payload;
}

it('defaults jwt user agent validation to enabled', function (): void {
    expect(config('app.jwt_skip_ip_ua_validation'))->toBeFalse();
});

it('keeps jwt validation enabled in the docker production env template', function (): void {
    $envDocker = file_get_contents(base_path('.env.docker'));

    expect($envDocker)->toContain('JWT_SKIP_IP_UA_VALIDATION=false');
});

it('skips fingerprint validation after checking credential revocation when configured', function (): void {
    config([
        'app.jwt_skip_ip_ua_validation' => true,
        'app.front_api_secret' => 'front-secret',
    ]);

    mockJwtPayloadWithUserAgent('Valid Browser');

    $middleware = new AuthenticateJWT();
    $request = createJwtMiddlewareRequest('Different Browser');

    $response = $middleware->handle($request, fn (): \Illuminate\Http\Response => response('ok'));

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getContent())->toBe('ok');
});

it('rejects jwt requests when user agent does not match token claim', function (): void {
    config([
        'app.jwt_skip_ip_ua_validation' => false,
        'app.front_api_secret' => 'front-secret',
    ]);

    mockJwtPayloadWithUserAgent('Mozilla/5.0 (Valid Browser)');
    $guard = Mockery::mock(\Tymon\JWTAuth\JWTGuard::class);
    $guard->shouldReceive('invalidate')->once();
    Auth::shouldReceive('guard')->with('api')->andReturn($guard);

    $middleware = new AuthenticateJWT();
    $request = createJwtMiddlewareRequest('Different Browser');

    $response = $middleware->handle($request, fn (): \Illuminate\Http\Response => response('ok'));

    expect($response->getStatusCode())->toBe(401)
        ->and($response->getData(true)['message'])->toBe('Origin User Agent is invalid');
});
