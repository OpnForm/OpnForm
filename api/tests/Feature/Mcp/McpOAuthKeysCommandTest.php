<?php

use App\Support\Mcp\McpOAuthReadiness;
use Illuminate\Support\Facades\File;
use Laravel\Passport\Passport;

function temporaryPassportKeyPair(): array
{
    $key = openssl_pkey_new([
        'private_key_bits' => 2048,
        'private_key_type' => OPENSSL_KEYTYPE_RSA,
    ]);
    openssl_pkey_export($key, $privateKey);
    $details = openssl_pkey_get_details($key);

    return [$privateKey, $details['key']];
}

beforeEach(function (): void {
    $this->originalPassportKeyPath = Passport::$keyPath;
    $this->emptyPassportKeyPath = storage_path('framework/testing/passport-keys-'.uniqid());
    File::ensureDirectoryExists($this->emptyPassportKeyPath);
    Passport::loadKeysFrom($this->emptyPassportKeyPath);
    config()->set('passport.private_key');
    config()->set('passport.public_key');
});

afterEach(function (): void {
    Passport::$keyPath = $this->originalPassportKeyPath;
    File::deleteDirectory($this->emptyPassportKeyPath);
});

it('accepts a valid stable Passport key pair from the environment', function (): void {
    [$privateKey, $publicKey] = temporaryPassportKeyPair();
    config()->set('passport.private_key', str_replace("\n", '\\n', $privateKey));
    config()->set('passport.public_key', str_replace("\n", '\\n', $publicKey));

    $this->artisan('mcp:check-oauth-keys --environment-only')
        ->expectsOutputToContain('configured and valid')
        ->assertSuccessful();
});

it('reports every stored key with permissions refused by Passport', function (int $privateMode, int $publicMode, string $affected): void {
    config()->set([
        'app.url' => 'https://forms.example.com',
        'app.front_url' => 'https://forms.example.com',
        'oauth.enabled' => true,
    ]);

    [$privateKey, $publicKey] = temporaryPassportKeyPair();
    File::put(Passport::keyPath('oauth-private.key'), $privateKey);
    File::put(Passport::keyPath('oauth-public.key'), $publicKey);
    chmod(Passport::keyPath('oauth-private.key'), $privateMode);
    chmod(Passport::keyPath('oauth-public.key'), $publicMode);

    $readiness = app(McpOAuthReadiness::class)->inspect();
    expect($readiness['ready'])->toBeFalse()
        ->and(array_column($readiness['blockers'], 'code'))->toBe(['passport_keys_permissions'])
        ->and($readiness['blockers'][0]['message'])->toContain($affected);

    $this->artisan('mcp:check-oauth-keys')
        ->expectsOutputToContain($affected)
        ->assertFailed();

    chmod(Passport::keyPath('oauth-private.key'), 0600);
    chmod(Passport::keyPath('oauth-public.key'), 0640);
    expect(app(McpOAuthReadiness::class)->inspect()['ready'])->toBeTrue();
    $this->artisan('mcp:check-oauth-keys')->assertSuccessful();
})->with([
    'public key on first boot' => [0600, 0644, 'oauth-public.key'],
    'private key only' => [0775, 0660, 'oauth-private.key'],
    'both keys after restart' => [0775, 0775, 'oauth-private.key and oauth-public.key'],
])->skip(PHP_OS_FAMILY === 'Windows');

it('fails when Passport keys are missing', function (): void {
    $this->artisan('mcp:check-oauth-keys --environment-only')
        ->expectsOutputToContain('requires both')
        ->assertFailed();
});

it('fails when only one Passport environment key is configured', function (): void {
    [$privateKey] = temporaryPassportKeyPair();
    config()->set('passport.private_key', $privateKey);

    $this->artisan('mcp:check-oauth-keys --environment-only')
        ->expectsOutputToContain('requires both')
        ->assertFailed();
});

it('fails when Passport keys do not belong to the same pair', function (): void {
    [$privateKey] = temporaryPassportKeyPair();
    [, $publicKey] = temporaryPassportKeyPair();
    config()->set('passport.private_key', $privateKey);
    config()->set('passport.public_key', $publicKey);

    $this->artisan('mcp:check-oauth-keys --environment-only')
        ->expectsOutputToContain('do not belong to the same pair')
        ->assertFailed();
});

it('checks OAuth keys before running Vapor migrations', function (): void {
    $vaporConfig = file_get_contents(base_path('vapor.yml'));
    $checkBeforeMigrate = '/deploy:\s*\n\s*- "php artisan mcp:check-oauth-keys --environment-only"\s*\n\s*- "php artisan migrate --force"/';

    expect(preg_match_all($checkBeforeMigrate, $vaporConfig))->toBe(2);
});
