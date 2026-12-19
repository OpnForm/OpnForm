<?php

use App\Http\Middleware\Authenticate;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;

function unauthenticatedException(Request $request): AuthenticationException
{
    try {
        app(Authenticate::class)->handle($request, fn (): \Illuminate\Http\Response => response('ok'));
    } catch (AuthenticationException $exception) {
        return $exception;
    }

    throw new RuntimeException('Expected an AuthenticationException.');
}

it('passes the front-end login URL as the redirect path for browser requests', function (): void {
    $request = Request::create('/forms', 'GET');

    expect(unauthenticatedException($request)->redirectTo($request))
        ->toBe(front_url('login'));
});

it('passes no redirect path for JSON requests', function (): void {
    $request = Request::create('/forms', 'GET', server: ['HTTP_ACCEPT' => 'application/json']);

    expect(unauthenticatedException($request)->redirectTo($request))->toBeNull();
});
