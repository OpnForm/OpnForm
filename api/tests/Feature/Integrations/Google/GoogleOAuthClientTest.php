<?php

use App\Events\Forms\FormSubmitted;
use App\Events\Models\FormIntegrationCreated;
use App\Integrations\Google\GoogleAuthenticationException;
use App\Integrations\Google\GoogleOAuthClient;
use App\Integrations\OAuth\OAuthProviderService as Provider;
use App\Listeners\Forms\FormIntegrationCreatedHandler;
use App\Listeners\Forms\NotifyFormSubmission;
use App\Models\Integration\FormIntegration;
use App\Models\OAuthProvider;
use App\Service\FormImport\FormImportException;
use App\Service\FormImport\Importers\GoogleFormsImporter;
use App\Service\OAuth\OAuthProviderService;
use App\Service\OAuth\OAuthUserDataService;
use Google\Client as GoogleClient;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;

beforeEach(function (): void {
    Mail::fake();
    Http::preventStrayRequests();
    config(['services.google.client_id' => 'fixture', 'services.google.client_secret' => 'fixture']);
    $this->user = $this->actingAsUser();
    $this->responses = new MockHandler();
    $this->requests = [];
    // Record the final request after Google's authorization middleware runs.
    $stack = HandlerStack::create(Middleware::history($this->requests)($this->responses));
    app()->bind(GoogleClient::class, function () use ($stack): GoogleClient {
        $client = new GoogleClient();
        $client->setHttpClient(new Client(['handler' => $stack, 'http_errors' => false]));

        return $client;
    });
});

it('stores the Google redirect lifetime and clears a previous expiry when it is unknown', function (): void {
    $this->freezeTime();
    $account = (new SocialiteUser())->map(['id' => 'fixture', 'name' => 'Test', 'email' => $this->user->email])
        ->setToken('first')->setRefreshToken('keep')->setExpiresIn(712);
    $driver = Mockery::mock(GoogleProvider::class);
    $driver->shouldReceive('stateless', 'redirectUrl')->andReturnSelf();
    $driver->shouldReceive('user')->andReturn($account);
    Socialite::shouldReceive('driver')->with('google')->andReturn($driver);

    $data = app(OAuthUserDataService::class)->extractFromRedirect(Provider::Google);
    $service = app(OAuthProviderService::class);
    $link = $service->createOrUpdateProvider($this->user, Provider::Google, $data);
    expect($link->fresh()->token_expires_at->timestamp)->toBe(now()->timestamp + 712);

    $service->createOrUpdateProvider($this->user, Provider::Google, [
        ...$data, 'access_token' => 'second', 'expires_in' => null, 'refresh_token' => ' ',
    ]);
    expect($link->refresh()->token_expires_at)->toBeNull()->and($link->refresh_token)->toBe('keep');
});

it('preserves integration credentials during Google sign-in', function (Provider $login): void {
    $link = OAuthProvider::factory()->for($this->user)->create(['scopes' => ['drive.file']]);
    $updated = app(OAuthProviderService::class)->createOrUpdateProvider($this->user, $login, [
        'provider_user_id' => $link->provider_user_id,
        'access_token' => 'login-only',
        'refresh_token' => $login === Provider::Google ? 'login-refresh' : null,
        'name' => 'Updated profile',
        'scopes' => ['profile'],
    ], isLogin: true);

    expect($updated->id)->toBe($link->id)
        ->and($updated->name)->toBe('Updated profile')
        ->and($updated->access_token)->toBe('ac_test')
        ->and($updated->refresh_token)->toBe('re_test')
        ->and($updated->token_expires_at->timestamp)->toBe($link->token_expires_at->timestamp)
        ->and($updated->scopes)->toBe(['drive.file']);
})->with([Provider::Google, Provider::GoogleOneTap]);

it('uses a valid access token independently of the last profile edit', function (): void {
    $provider = OAuthProvider::factory()->for($this->user)->create([
        'updated_at' => now()->subDay(), 'token_expires_at' => now()->addMinutes(10), 'refresh_token' => '',
    ]);
    $oauth = new GoogleOAuthClient($provider);
    expect($oauth->getAccessTokenString())->toBe('ac_test')
        ->and($oauth->getClient()->isAccessTokenExpired())->toBeFalse()
        ->and($this->requests)->toBeEmpty();
});

it('renews once before use and persists the actual lifetime and any rotation', function ($seconds, $rotation, $expected): void {
    $provider = OAuthProvider::factory()->for($this->user)->create([
        'token_expires_at' => $seconds === null ? null : now()->addSeconds($seconds),
    ]);
    $this->responses->append(new Response(200, [], json_encode([
        'access_token' => 'renewed', 'expires_in' => 413, ...$rotation,
    ])));
    $start = time();
    $oauth = new GoogleOAuthClient($provider);
    expect($oauth->getClient()->getAccessToken()['access_token'])->toBe('renewed')
        ->and($oauth->getAccessTokenString())->toBe('renewed')
        ->and($provider->refresh()->refresh_token)->toBe($expected)
        ->and($provider->token_expires_at->timestamp)->toBeBetween($start + 413, time() + 413)
        ->and($this->requests)->toHaveCount(1);
    parse_str((string) $this->requests[0]['request']->getBody(), $body);
    expect($body['grant_type'])->toBe('refresh_token')->and($body['refresh_token'])->toBe('re_test');
})->with([
    'expired with a recent profile edit' => [-10, [], 're_test'],
    'missing legacy expiry' => [null, ['refresh_token' => ''], 're_test'],
    'within the SDK safety margin' => [15, ['refresh_token' => 'rotated'], 'rotated'],
]);

it('does not persist or return an unusable renewal', function ($status, $payload, $reconnect): void {
    $provider = OAuthProvider::factory()->for($this->user)->create(['token_expires_at' => now()->subMinute()]);
    $this->responses->append(new Response($status, [], json_encode($payload)));
    $oauth = new GoogleOAuthClient($provider);
    expect(fn (): GoogleClient => $oauth->getClient())->toThrow(function (GoogleAuthenticationException $e) use ($reconnect): void {
        expect($e->requiresReconnect)->toBe($reconnect)->and($e->getMessage())->not->toContain('sensitive');
    });
    expect($provider->refresh()->access_token)->toBe('ac_test')
        ->and($provider->refresh_token)->toBe('re_test')
        ->and($provider->token_expires_at->isPast())->toBeTrue()
        ->and($this->requests)->toHaveCount(1);
})->with([
    'revoked' => [400, ['error' => 'invalid_grant', 'error_description' => 'sensitive'], true],
    'invalid client' => [401, ['error' => 'invalid_client'], false],
    'unauthorized client' => [401, ['error' => 'unauthorized_client'], false],
    'unauthorized' => [401, ['error' => 'unauthorized'], true],
    'transient' => [503, ['error' => 'temporarily_unavailable'], false],
    'missing token' => [200, ['expires_in' => 3600], false],
    'missing expiry' => [200, ['access_token' => 'bad'], false],
    'too short' => [200, ['access_token' => 'bad', 'refresh_token' => 'bad', 'expires_in' => 12], false],
    'error despite token' => [200, ['error' => 'invalid_grant', 'access_token' => 'bad', 'expires_in' => 900], true],
]);

it('does not overwrite a concurrent Google reconnect', function (): void {
    $provider = OAuthProvider::factory()->for($this->user)->create(['token_expires_at' => now()->subMinute()]);
    $this->responses->append(function () use ($provider): Response {
        $provider->fresh()->update(['access_token' => 'other', 'refresh_token' => 'new', 'token_expires_at' => now()->addHour()]);

        return new Response(200, [], '{"access_token":"late","refresh_token":"stale","expires_in":900}');
    });

    expect((new GoogleOAuthClient($provider))->getAccessTokenString())->toBe('other');
    expect($provider->refresh()->access_token)->toBe('other')->and($provider->refresh_token)->toBe('new');
});

it('requests a reconnect if the provider is removed during a renewal', function (int $status): void {
    $provider = OAuthProvider::factory()->for($this->user)->create(['token_expires_at' => now()->subMinute()]);
    $this->responses->append(function () use ($provider, $status): Response {
        $provider->fresh()->delete();

        return new Response($status, [], $status === 200
            ? '{"access_token":"late","expires_in":900}'
            : '{"error":"temporarily_unavailable"}');
    });

    expect(fn (): GoogleClient => (new GoogleOAuthClient($provider))->getClient())
        ->toThrow(GoogleAuthenticationException::class, GoogleAuthenticationException::RECONNECT);
    expect($provider->fresh())->toBeNull()->and($this->requests)->toHaveCount(1);
})->with([200, 503]);

it('creates exactly one workbook after renewing a legacy link and uses the new token throughout setup', function (bool $reconnect): void {
    $form = $this->createForm($this->user, $this->createUserWorkspace($this->user));
    $provider = OAuthProvider::factory()->for($this->user)->create(['token_expires_at' => null]);
    $integration = FormIntegration::factory()->for($form)->for($provider, 'provider')->createQuietly([
        'integration_id' => 'google_sheets',
    ]);
    $this->responses->append(
        $reconnect ? function () use ($provider): Response {
            $provider->fresh()->update([
                'access_token' => 'renewed', 'refresh_token' => 'reconnected', 'token_expires_at' => now()->addHour(),
            ]);

            return new Response(400, [], '{"error":"invalid_grant"}');
        } : new Response(200, [], '{"access_token":"renewed","expires_in":600}'),
        new Response(200, [], '{"spreadsheetId":"saved","spreadsheetUrl":"fixture"}'),
        new Response(200, [], '{}'),
        new Response(200, [], '{}'),
    );

    (new FormIntegrationCreatedHandler())->handle(new FormIntegrationCreated($integration));

    expect($integration->fresh()->data->spreadsheet_id)->toBe('saved')
        ->and($integration->events()->count())->toBe(0)
        ->and($this->requests)->toHaveCount(4);
    $writes = array_column(array_slice($this->requests, 1), 'request');
    expect(array_map(fn ($request): string => $request->getUri()->getPath(), $writes))->toBe([
        '/v4/spreadsheets', '/v4/spreadsheets/saved:batchUpdate', '/v4/spreadsheets/saved/values:batchUpdate',
    ]);
    foreach ($writes as $request) {
        expect($request->getHeaderLine('Authorization'))->toBe('Bearer renewed');
    }
})->with(['normal renewal' => false, 'concurrent reconnect before refusal' => true]);

it('records a setup reconnect without replaying workbook creation', function ($operation, $expectedRequests): void {
    $form = $this->createForm($this->user, $this->createUserWorkspace($this->user));
    $provider = OAuthProvider::factory()->for($this->user)->create([
        'token_expires_at' => now()->subMinute(), 'refresh_token' => $operation === 'oauth' ? '' : 'refresh',
    ]);
    $integration = FormIntegration::factory()->for($form)->for($provider, 'provider')->createQuietly([
        'integration_id' => 'google_sheets',
    ]);
    $this->responses->append(new Response(200, [], '{"access_token":"renewed","expires_in":600}'));
    if ($operation === 'spreadsheets.batchUpdate') {
        $this->responses->append(new Response(200, [], '{"spreadsheetId":"saved","spreadsheetUrl":"fixture"}'));
    }
    $this->responses->append(new Response(401, [], '{"error":{"message":"sensitive"}}'));

    (new FormIntegrationCreatedHandler())->handle(new FormIntegrationCreated($integration));

    $event = $integration->events()->sole();
    expect($event->status)->toBe('error')->and($event->data->status)->toBe(401)
        ->and($event->data->operation)->toBe($operation)
        ->and($event->data->message)->toContain('reconnect')->not->toContain('sensitive')
        ->and($this->requests)->toHaveCount($expectedRequests);
    if ($expectedRequests > 0) {
        $request = $this->requests[1]['request'];
        expect($request->getMethod())->toBe('POST')->and($request->getUri()->getPath())->toBe('/v4/spreadsheets')
            ->and($request->getHeaderLine('Authorization'))->toBe('Bearer renewed');
    }
    if ($operation === 'spreadsheets.batchUpdate') {
        expect($integration->fresh()->data->spreadsheet_id)->toBe('saved');
    }
})->with([['oauth', 0], ['spreadsheets.create', 2], ['spreadsheets.batchUpdate', 3]]);

it('stops submission on a Sheets 401, including during optional layout checks', function ($operation): void {
    $form = $this->createForm($this->user, $this->createUserWorkspace($this->user));
    $provider = OAuthProvider::factory()->for($this->user)->create();
    $integration = FormIntegration::factory()->for($form)->for($provider, 'provider')->createQuietly([
        'integration_id' => 'google_sheets',
        'data' => ['spreadsheet_id' => 'saved', 'columns' => [['id' => 'name', 'name' => 'Name']]],
    ]);
    $event = new FormSubmitted($form, ['name' => 'Test']);
    if ($operation === 'spreadsheets.values.append') {
        $event->isResubmission = true;
        $this->responses->append(new Response(200, [], '{}'));
    }
    $this->responses->append(new Response(401, [], '{"error":{"message":"sensitive"}}'));

    $delivery = NotifyFormSubmission::getIntegrationHandler($event, $integration)->run();

    expect($delivery->status)->toBe('error')->and($delivery->data->operation)->toBe($operation)
        ->and($delivery->data->message)->toContain('reconnect')->not->toContain('sensitive')
        ->and($this->requests)->toHaveCount($operation === 'spreadsheets.get' ? 1 : 2);
})->with(['spreadsheets.get', 'spreadsheets.values.append']);

it('limits Forms to one renewal and only retries the read with a valid token', function ($expired, $refused, $reads): void {
    $provider = OAuthProvider::factory()->for($this->user)->create([
        'token_expires_at' => $expired ? now()->subHour() : now()->addHour(),
    ]);
    $this->responses->append($refused
        ? new Response(400, [], '{"error":"invalid_grant","error_description":"sensitive"}')
        : new Response(200, [], '{"access_token":"renewed","expires_in":600}'));
    Http::fake(['forms.googleapis.com/*' => Http::response('Unauthorized', 401)]);
    $import = fn (): array => app(GoogleFormsImporter::class)->import([
        'url' => 'https://docs.google.com/forms/d/fixture/edit', 'oauth_provider_id' => $provider->id,
    ]);

    expect($import)->toThrow(FormImportException::class, 'reconnect');
    Http::assertSentCount($reads);
    expect($this->requests)->toHaveCount(1);
    if (!$refused) {
        Http::assertSent(fn ($request): bool => $request->hasHeader('Authorization', 'Bearer renewed'));
    }
})->with([
    'persistent 401' => [false, false, 2],
    'forced refresh refused' => [false, true, 1],
    'already renewed before the read' => [true, false, 1],
    'initial refresh refused' => [true, true, 0],
]);
