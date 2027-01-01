<?php

use App\Enterprise\Oidc\Models\IdentityConnection;
use App\Enterprise\Oidc\OidcLinkService;
use App\Enterprise\Oidc\ProvisioningService;
use App\Models\User;
use App\Models\Workspace;
use App\Service\CustomDomainOwnershipService;
use Illuminate\Support\Facades\Notification;

require_once __DIR__.'/../../../TestHelpers/OidcTestHelpers.php';

uses()->group('oidc', 'feature');

beforeEach(function (): void {
    config(['app.self_hosted' => true, 'cashier.key' => null]);
    $this->admin = User::factory()->create(['email' => 'admin@company.com']);
    $this->actingAs($this->admin);
    $this->workspace = Workspace::factory()->create();
    $this->admin->workspaces()->attach($this->workspace, ['role' => User::ROLE_ADMIN]);
    $this->path = "/open/workspaces/{$this->workspace->id}/oidc-connections";
    $this->data = [
        'name' => 'Company SSO',
        'slug' => 'company-sso',
        'domain' => ' Company.COM ',
        'issuer' => 'https://idp.company.com',
        'client_id' => 'company',
        'client_secret' => 'test-secret',
    ];
    $this->ownership = $this->partialMock(CustomDomainOwnershipService::class)->shouldAllowMockingProtectedMethods();
});

it('routes only the exact domain after its workspace TXT proof succeeds', function (): void {
    config(['oidc.force_login' => true]);
    $challenge = $this->ownership->challenge($this->workspace->id, 'company.com');
    $other = $this->ownership->challenge($this->workspace->id + 1, 'company.com');
    $this->ownership->shouldReceive('txtRecords')->with($challenge['host'])->times(3)
        ->andReturn([], [['txt' => $other['value']]], [['txt' => $challenge['value']]]);

    $id = $this->postJson($this->path, $this->data + ['domain_verified_at' => now()])
        ->assertCreated()->assertJsonPath('domain', 'company.com')->assertJsonPath('domain_verified_at', null)->json('id');
    $path = "{$this->path}/{$id}";
    $this->getJson("{$path}/domain-verification")->assertOk()
        ->assertExactJson(['domain_verified_at' => null, 'challenge' => $challenge]);
    $this->postJson("{$path}/verify-domain")->assertUnprocessable()->assertJsonStructure(['message']);
    expect(IdentityConnection::findOrFail($id)->domain_verified_at)->toBeNull();
    $this->getJson(route('content.feature-flags'))->assertJsonPath('oidc.forced', false)->assertJsonPath('oidc.available', false);
    $this->app['auth']->forgetGuards();
    $this->postJson('/auth/oidc/options', ['email' => 'user@company.com'])->assertJsonPath('action', 'fallback');

    $this->actingAs($this->admin);
    $this->postJson("{$path}/verify-domain")->assertOk()->assertJsonMissingPath('client_secret')
        ->assertJsonPath('domain_verified_at', fn ($date): bool => is_string($date));
    expect(IdentityConnection::findOrFail($id)->domain_verified_at)->not->toBeNull();
    $this->getJson(route('content.feature-flags'))->assertJsonPath('oidc.forced', true)->assertJsonPath('oidc.available', true);
    $this->app['auth']->forgetGuards();
    $this->postJson('/auth/oidc/options', ['email' => 'user@company.com'])
        ->assertExactJson(['action' => 'redirect', 'slug' => 'company-sso']);
    $this->postJson('/auth/oidc/options', ['email' => 'user@mail.company.com'])->assertJsonPath('action', 'blocked');
});

it('reuses existing TXT proofs and only rechecks DNS when the domain changes', function (): void {
    $record = $this->ownership->challenge($this->workspace->id, 'company.com');
    $this->ownership->shouldReceive('txtRecords')->with($record['host'])->twice()->andReturn([['txt' => $record['value']]]);
    $this->ownership->shouldReceive('txtRecords')->with('_opnform-verification.mail.company.com')->once()->andReturn([]);

    $created = $this->postJson($this->path, $this->data)->assertCreated();
    $path = $this->path . '/' . $created->json('id');
    expect($created->json('domain_verified_at'))->not->toBeNull();
    $this->patchJson($path, ['domain' => ' COMPANY.com '])->assertOk()
        ->assertJsonPath('domain_verified_at', $created->json('domain_verified_at'));
    $this->patchJson($path, ['domain' => ' Mail.Company.com ', 'domain_verified_at' => now()])
        ->assertOk()->assertJsonPath('domain', 'mail.company.com')->assertJsonPath('domain_verified_at', null);
    $this->app['auth']->forgetGuards();
    $this->postJson('/auth/oidc/options', ['email' => 'user@mail.company.com'])->assertJsonPath('action', 'fallback');
    $this->actingAs($this->admin);
    $this->patchJson($path, ['domain' => 'company.com'])->assertOk()
        ->assertJsonPath('domain_verified_at', fn ($date): bool => is_string($date));
});

it('rejects duplicate domains in other workspaces on create and update', function (): void {
    $this->ownership->shouldNotReceive('txtRecords');
    IdentityConnection::factory()->forWorkspace()->create(['domain' => 'company.com']);
    $this->postJson($this->path, $this->data)->assertUnprocessable()->assertJsonValidationErrors('domain');

    $connection = IdentityConnection::factory()->forWorkspace($this->workspace)->create(['domain' => 'mail.company.com']);
    $this->patchJson("{$this->path}/{$connection->id}", ['domain' => ' Company.COM '])
        ->assertUnprocessable()->assertJsonValidationErrors('domain');
});

it('reserves the normalized domain of a mixed-case legacy connection', function (): void {
    IdentityConnection::factory()->forWorkspace()->create(['domain' => 'Company.COM', 'domain_verified_at' => now()]);
    $this->ownership->shouldReceive('verify')->andReturnTrue();

    $this->postJson($this->path, $this->data)->assertUnprocessable()->assertJsonValidationErrors('domain');
});

it('rechecks domain availability after DNS when another workspace saved first', function (bool $editing): void {
    $this->ownership->shouldReceive('verify')->once()->andReturnUsing(function (): bool {
        IdentityConnection::factory()->forWorkspace()->create(['domain' => 'company.com']);

        return true;
    });

    if ($editing) {
        $connection = IdentityConnection::factory()->forWorkspace($this->workspace)->create(['domain' => 'old.company.com']);
        $response = $this->patchJson("{$this->path}/{$connection->id}", ['domain' => 'company.com']);
    } else {
        $response = $this->postJson($this->path, $this->data);
    }

    $response->assertUnprocessable()->assertJsonValidationErrors('domain');
    expect(IdentityConnection::where('domain', 'company.com')->count())->toBe(1);
})->with([false, true]);

it('returns a localized DNS error when the TXT proof is missing', function (): void {
    $connection = IdentityConnection::factory()->forWorkspace($this->workspace)->create();
    $this->ownership->shouldReceive('verify')->once()->andReturnFalse();

    $this->postJson("{$this->path}/{$connection->id}/verify-domain", [], ['Accept-Language' => 'fr'])
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'enregistrement TXT'));
});

it('reserves room for the TXT prefix on new domains without blocking legacy edits', function (): void {
    $this->ownership->shouldNotReceive('txtRecords');
    $domain = str_repeat(str_repeat('a', 55).'.', 4).'company.com';
    $this->postJson($this->path, ['domain' => $domain] + $this->data)
        ->assertUnprocessable()->assertJsonValidationErrors('domain');

    $connection = IdentityConnection::factory()->forWorkspace($this->workspace)->create([
        'domain' => $domain,
        'domain_verified_at' => now(),
    ]);
    $this->patchJson("{$this->path}/{$connection->id}", ['domain' => $domain, 'name' => 'Updated'])->assertOk();
    $this->patchJson("{$this->path}/{$connection->id}", ['domain' => 'new.'.$domain])
        ->assertUnprocessable()->assertJsonValidationErrors('domain');
});

it('requires both the right workspace and update permission for domain verification', function (): void {
    $connection = IdentityConnection::factory()->forWorkspace()->create();
    $this->ownership->shouldNotReceive('challenge');
    $this->ownership->shouldNotReceive('verify');
    $this->getJson("{$this->path}/{$connection->id}/domain-verification")->assertNotFound();
    $this->postJson("{$this->path}/{$connection->id}/verify-domain")->assertNotFound();

    $path = "/open/workspaces/{$connection->workspace_id}/oidc-connections/{$connection->id}";
    $this->getJson("{$path}/domain-verification")->assertForbidden();
    $this->postJson("{$path}/verify-domain")->assertForbidden();
});

it('discards the verification result if the domain changed during the lookup', function (): void {
    $connection = IdentityConnection::factory()->forWorkspace($this->workspace)->create(['domain' => 'company.com']);
    $this->ownership->shouldReceive('verify')->once()->andReturnUsing(function () use ($connection): bool {
        $connection->update(['domain' => 'new.company.com']);

        return true;
    });

    $this->postJson("{$this->path}/{$connection->id}/verify-domain", [], ['Accept-Language' => 'fr'])
        ->assertConflict()->assertJsonPath('message', 'Le domaine a changé. Actualisez la page et réessayez.');
    expect($connection->fresh()->domain_verified_at)->toBeNull();
});

it('preserves routing, linking and account creation for migrated connections even with duplicate domains', function (): void {
    Notification::fake();
    $migration = require database_path('migrations/2027_01_01_000000_add_domain_verified_at_to_identity_connections.php');
    $migration->down();
    $connection = IdentityConnection::factory()->forWorkspace($this->workspace)->create(['domain' => 'company.com']);
    $duplicate = IdentityConnection::factory()->forWorkspace()->disabled()->create(['domain' => 'company.com']);
    $migration->up();

    expect($connection->refresh()->domain_verified_at)->not->toBeNull()
        ->and($duplicate->refresh()->domain_verified_at)->not->toBeNull()
        ->and(IdentityConnection::factory()->create()->refresh()->domain_verified_at)->toBeNull();
    $this->ownership->shouldNotReceive('txtRecords');
    $this->patchJson("{$this->path}/{$connection->id}", ['domain' => 'company.com', 'name' => 'Updated'])->assertOk();
    $this->app['auth']->forgetGuards();
    $this->postJson('/auth/oidc/options', ['email' => $this->admin->email])
        ->assertExactJson(['action' => 'redirect', 'slug' => $connection->slug]);

    $this->actingAs($this->admin);
    $token = app(OidcLinkService::class)->createLinkToken($connection->id, 'legacy', $this->admin->email, []);
    $this->postJson('/auth/oidc/link', ['link_token' => $token])->assertOk()->assertJsonPath('linked', true);
    $this->assertDatabaseHas('user_identities', ['connection_id' => $connection->id, 'user_id' => $this->admin->id]);

    $claims = createValidIdTokenClaims($connection, 'new-member');
    $claims['email'] = 'new@company.com';
    $member = app(ProvisioningService::class)->provisionUser($connection, createMockSocialiteUser($claims['email']), $claims);
    expect($member->email_verified_at)->not->toBeNull();
    $this->assertDatabaseHas('user_identities', ['connection_id' => $connection->id, 'user_id' => $member->id, 'subject' => 'new-member']);
});

it('lets the workspace explicitly correct the case of its legacy domain without another TXT check', function (string $domain): void {
    $connection = IdentityConnection::factory()->forWorkspace($this->workspace)->create([
        'domain' => $domain,
        'domain_verified_at' => now()->subDay(),
    ]);
    $this->ownership->shouldNotReceive('txtRecords');

    $this->patchJson("{$this->path}/{$connection->id}", ['domain' => strtolower($domain)])
        ->assertOk()->assertJsonPath('domain', strtolower($domain));
    expect($connection->fresh()->domain_verified_at->equalTo($connection->domain_verified_at))->toBeTrue();
})->with(['Company.COM', str_repeat(str_repeat('a', 55).'.', 4).'Company.COM']);

it('keeps the existing exact route when two legacy domains differ only by case', function (): void {
    $migration = require database_path('migrations/2027_01_01_000000_add_domain_verified_at_to_identity_connections.php');
    $migration->down();
    $mixed = IdentityConnection::factory()->forWorkspace($this->workspace)->create(['domain' => 'Company.COM']);
    $active = IdentityConnection::factory()->forWorkspace()->create(['domain' => 'company.com']);
    $migration->up();

    $this->ownership->shouldNotReceive('txtRecords');
    $this->patchJson("{$this->path}/{$mixed->id}", ['domain' => 'Company.COM', 'name' => 'Renamed'])
        ->assertOk()->assertJsonPath('domain', 'Company.COM');
    $this->patchJson("{$this->path}/{$mixed->id}", ['domain' => 'company.com'])
        ->assertUnprocessable()->assertJsonValidationErrors('domain');
    $this->app['auth']->forgetGuards();
    $this->postJson('/auth/oidc/options', ['email' => 'user@company.com'])
        ->assertExactJson(['action' => 'redirect', 'slug' => $active->slug]);
});
