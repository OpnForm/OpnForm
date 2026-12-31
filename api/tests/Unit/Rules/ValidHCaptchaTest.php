<?php

use App\Rules\ValidHCaptcha;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

it('uses the hCaptcha verification endpoint by default', function (): void {
    expect(config('services.h_captcha.verify_url'))->toBe(ValidHCaptcha::H_CAPTCHA_VERIFY_URL);
    Http::fake([
        ValidHCaptcha::H_CAPTCHA_VERIFY_URL => Http::response(['success' => true]),
    ]);

    expect((new ValidHCaptcha())->passes('h-captcha-response', 'valid-token'))->toBeTrue();

    Http::assertSent(
        fn (Request $request): bool =>
        $request->url() === ValidHCaptcha::H_CAPTCHA_VERIFY_URL
        && $request['secret'] === config('services.h_captcha.secret_key')
        && $request['response'] === 'valid-token'
    );
});

it('uses an administrator-configured compatible verification endpoint', function (): void {
    $verifyUrl = 'https://captcha.example.test/siteverify';
    config()->set('services.h_captcha.verify_url', $verifyUrl);
    Http::fake([
        $verifyUrl => Http::response(['success' => true]),
    ]);

    expect((new ValidHCaptcha())->passes('h-captcha-response', 'fcaptcha-token'))->toBeTrue();

    Http::assertSent(
        fn (Request $request): bool =>
        $request->url() === $verifyUrl
        && $request['response'] === 'fcaptcha-token'
    );
});

it('rejects a token when the configured verifier rejects it', function (): void {
    $verifyUrl = 'https://captcha.example.test/siteverify';
    config()->set('services.h_captcha.verify_url', $verifyUrl);
    Http::fake([
        $verifyUrl => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']]),
    ]);

    expect((new ValidHCaptcha())->passes('h-captcha-response', 'rejected-token'))->toBeFalse();
});
