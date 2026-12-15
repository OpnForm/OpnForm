<?php

use App\Http\Resources\FormResource;

beforeEach(function (): void {
    config([
        'app.self_hosted' => false,
        'app.front_url' => 'https://app.example.test',
        'custom-domains.enabled' => true,
        'opnform.custom_code.enable_self_hosted' => false,
    ]);

    $this->code = [
        'custom_code' => '<meta name="form-custom-code" content="enabled">',
        'properties' => [
            ['id' => 'name', 'name' => 'Name', 'type' => 'text'],
            ['id' => 'code', 'name' => 'Code', 'type' => 'nf-code', 'content' => '<p>Custom block</p>'],
        ],
    ];
});

it('applies the same custom code policy on create and update', function (
    string $account,
    bool $registered,
    bool $allowed,
    bool $selfHosted = false,
    bool $optIn = false
): void {
    config(['app.self_hosted' => $selfHosted, 'opnform.custom_code.enable_self_hosted' => $optIn]);
    $user = $this->{$account}();
    $workspace = $this->createUserWorkspace($user);
    $domain = 'forms.example.test';
    if ($registered) {
        $workspace->forceFill(['custom_domains' => [$domain]])->save();
    }

    $form = $this->makeForm($user, $workspace);
    $payload = array_replace((new FormResource($form))->toArray(request()), $this->code, ['custom_domain' => $domain]);

    $response = $this->postJson(route('open.forms.store'), $payload)->assertSuccessful();
    $stored = $workspace->forms()->findOrFail($response->json('form.id'));

    expect($stored->custom_code)->toBe($allowed ? $this->code['custom_code'] : null)
        ->and(array_column($stored->properties, 'type'))->toBe($allowed ? ['text', 'nf-code'] : ['text']);

    $this->putJson(route('open.forms.update', $stored), $payload)->assertSuccessful();

    $stored->refresh();
    expect($stored->custom_code)->toBe($allowed ? $this->code['custom_code'] : null)
        ->and(array_column($stored->properties, 'type'))->toBe($allowed ? ['text', 'nf-code'] : ['text']);
})->with([
    'free, unregistered domain' => ['actingAsUser', false, false],
    'free, previously registered domain' => ['actingAsUser', true, false],
    'Pro, unregistered domain' => ['actingAsProUser', false, false],
    'Pro, registered domain' => ['actingAsProUser', true, true],
    'business, unregistered domain' => ['actingAsBusinessUser', false, false],
    'business, registered domain' => ['actingAsBusinessUser', true, true],
    'self-hosted opt-in disabled' => ['actingAsBusinessUser', true, false, true, false],
    'self-hosted opt-in enabled' => ['actingAsUser', false, true, true, true],
]);

it('filters custom code from already stored public forms without changing storage', function (
    string $account,
    array $registered,
    string $domain,
    ?string $requestDomain,
    bool $selfHosted,
    bool $optIn,
    bool $allowed,
    bool $domainsEnabled = true
): void {
    config([
        'app.self_hosted' => $selfHosted,
        'opnform.custom_code.enable_self_hosted' => $optIn,
        'custom-domains.enabled' => $domainsEnabled,
    ]);

    $user = $this->{$account}();
    $workspace = $this->createUserWorkspace($user);
    $workspace->forceFill(['custom_domains' => $registered])->save();
    $form = $this->createForm($user, $workspace, $this->code + ['custom_domain' => $domain, 'visibility' => 'public']);
    auth('api')->forgetUser();

    $headers = $requestDomain === null ? [] : ['x-custom-domain' => $requestDomain];
    $response = $this->getJson(route('forms.show', $form->slug), $headers)->assertOk();

    $response->assertJsonPath('custom_code', $allowed ? $this->code['custom_code'] : null);
    expect(array_column($response->json('properties'), 'type'))->toBe($allowed ? ['text', 'nf-code'] : ['text']);
    expect($form->refresh()->custom_code)->toBe($this->code['custom_code'])
        ->and(array_column($form->properties, 'type'))->toBe(['text', 'nf-code']);
})->with([
    'legacy bogus domain on main origin' => ['actingAsUser', [], 'forms.example.test', null, false, false, false],
    'registered domain on main origin' => ['actingAsBusinessUser', ['forms.example.test'], 'forms.example.test', null, false, false, false],
    'Pro on matching origin' => ['actingAsProUser', ['forms.example.test'], 'forms.example.test', 'forms.example.test', false, false, true],
    'Pro on main origin' => ['actingAsProUser', ['forms.example.test'], 'forms.example.test', null, false, false, false],
    'Pro on a different registered origin' => ['actingAsProUser', ['forms.example.test', 'other.example.test'], 'forms.example.test', 'other.example.test', false, false, false],
    'registered domain on matching origin' => ['actingAsBusinessUser', ['forms.example.test'], 'forms.example.test', 'forms.example.test', false, false, true],
    'wrong registered origin' => ['actingAsBusinessUser', ['forms.example.test', 'other.example.test'], 'forms.example.test', 'other.example.test', false, false, false],
    'custom domains disabled' => ['actingAsBusinessUser', ['forms.example.test'], 'forms.example.test', 'forms.example.test', false, false, false, false],
    'plan downgraded' => ['actingAsUser', ['forms.example.test'], 'forms.example.test', 'forms.example.test', false, false, false],
    'main host even if in registry' => ['actingAsBusinessUser', ['app.example.test'], 'app.example.test', 'app.example.test', false, false, false],
    'self-hosted opt-in disabled' => ['actingAsBusinessUser', ['forms.example.test'], 'forms.example.test', 'forms.example.test', true, false, false],
    'self-hosted opt-in enabled' => ['actingAsUser', [], '', null, true, true, true],
]);

it('preserves stored code when updating a form whose code access has been revoked', function (): void {
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $domain = 'forms.example.test';
    $workspace->forceFill(['custom_domains' => [$domain]])->save();
    $form = $this->createForm($user, $workspace, $this->code + ['custom_domain' => $domain, 'visibility' => 'public']);
    $payload = (new FormResource($form))->toArray(request());
    $payload['title'] = 'Updated form title';
    $payload['custom_code'] = '<p>Replacement head content</p>';
    $payload['properties'][1]['content'] = '<p>Replacement block content</p>';
    $payload['properties'][] = ['id' => 'new-code', 'name' => 'New Code', 'type' => 'nf-code', 'content' => '<p>New block</p>'];

    $this->putJson(route('open.forms.update', $form), $payload)->assertSuccessful();

    expect($form->refresh()->title)->toBe('Updated form title')
        ->and($form->custom_code)->toBe($this->code['custom_code'])
        ->and(array_column($form->properties, 'id'))->toBe(['name', 'code'])
        ->and($form->properties[1]['content'])->toBe($this->code['properties'][1]['content']);

    $this->getJson(route('forms.show', $form->slug), ['x-custom-domain' => $domain])
        ->assertOk()
        ->assertJsonPath('custom_code', null)
        ->assertJsonCount(1, 'properties');

    $payload['custom_code'] = null;
    $payload['properties'] = [$payload['properties'][0]];
    $this->putJson(route('open.forms.update', $form), $payload)->assertSuccessful();
    expect($form->refresh()->custom_code)->toBeNull()
        ->and(array_column($form->properties, 'id'))->toBe(['name']);
});

it('applies current code eligibility to a duplicate without changing the original', function (bool $allowed): void {
    $user = $allowed ? $this->actingAsProUser() : $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $domain = 'forms.example.test';
    $workspace->forceFill(['custom_domains' => [$domain]])->save();
    $form = $this->createForm($user, $workspace, $this->code + ['custom_domain' => $domain, 'visibility' => 'public']);

    $response = $this->postJson(route('open.forms.duplicate', $form))->assertSuccessful();
    $copy = $workspace->forms()->findOrFail($response->json('new_form.id'));

    expect($copy->slug)->not->toBe($form->slug)
        ->and($copy->custom_code)->toBe($allowed ? $this->code['custom_code'] : null)
        ->and(array_column($copy->properties, 'type'))->toBe($allowed ? ['text', 'nf-code'] : ['text'])
        ->and($form->refresh()->custom_code)->toBe($this->code['custom_code'])
        ->and(array_column($form->properties, 'type'))->toBe(['text', 'nf-code']);
})->with([false, true]);

it('preserves explicit workspace custom code grants for form code', function (): void {
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $domain = 'forms.example.test';
    $workspace->forceFill([
        'custom_domains' => [$domain],
        'plan_overrides' => ['features' => ['custom_code']],
    ])->save();
    $form = $this->createForm($user, $workspace, $this->code + ['custom_domain' => $domain, 'visibility' => 'public']);
    $this->actingAsGuest();

    $this->getJson(route('forms.show', $form->slug), ['x-custom-domain' => $domain])
        ->assertOk()
        ->assertJsonPath('custom_code', $this->code['custom_code'])
        ->assertJsonPath('properties.1.content', $this->code['properties'][1]['content']);
});

it('withholds hosted custom code until a public form is unlocked on its assigned domain', function (): void {
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $domain = 'forms.example.test';
    $workspace->forceFill(['custom_domains' => [$domain]])->save();
    $form = $this->createForm($user, $workspace, $this->code + [
        'custom_domain' => $domain,
        'visibility' => 'public',
        'password' => 'form-password',
    ]);
    $this->actingAsGuest();

    $route = route('forms.show', $form->slug);
    $headers = ['x-custom-domain' => $domain];
    $this->getJson($route, $headers)
        ->assertOk()
        ->assertJsonPath('is_password_protected', true)
        ->assertJsonPath('custom_code', null)
        ->assertJsonPath('properties', []);

    $this->getJson($route, $headers + ['form-password' => hash('sha256', 'form-password')])
        ->assertOk()
        ->assertJsonPath('is_password_protected', false)
        ->assertJsonPath('custom_code', $this->code['custom_code'])
        ->assertJsonCount(2, 'properties');
});

it('serves stored Pro form code on its assigned domain before and after publication', function (
    ?array $features,
    ?string $subscriptionType = 'default'
): void {
    $user = $subscriptionType === null ? $this->createAppSumoLicensedUser(tier: 3) : $this->createProUser();
    $this->actingAsUser($user);
    $subscription = $user->subscriptions()->first();
    $subscription?->update(['type' => $subscriptionType]);
    $workspace = $this->createUserWorkspace($user);
    $domain = 'forms.example.test';
    $code = [
        'custom_code' => '<script>document.body.dataset.globalMarker = "enabled"</script>',
        'properties' => $this->code['properties'],
    ];
    $workspace->forceFill([
        'custom_domains' => [$domain],
        'plan_overrides_subscription_id' => $features === null ? null : $subscription?->id,
        'plan_overrides' => $features === null ? null : ['features' => $features],
    ])->save();
    $form = $this->createForm($user, $workspace, $code + ['custom_domain' => $domain, 'visibility' => 'public']);
    $publicRoute = route('forms.show', $form->slug);
    $this->actingAsGuest();

    // The existing public form recovers on its assigned origin without a save.
    $this->getJson($publicRoute, ['x-custom-domain' => $domain])
        ->assertOk()
        ->assertJsonPath('custom_code', $code['custom_code'])
        ->assertJsonPath('properties.1.content', $code['properties'][1]['content']);

    $this->getJson($publicRoute)
        ->assertOk()
        ->assertJsonPath('custom_code', null)
        ->assertJsonCount(1, 'properties');

    $this->actingAsUser($user);
    $form->update(['visibility' => 'draft']);
    $payload = (new FormResource($form))->toArray(request());
    $payload['visibility'] = 'public';
    $this->putJson(route('open.forms.update', $form), $payload)->assertSuccessful();

    expect($form->refresh()->visibility)->toBe('public')
        ->and($form->custom_code)->toBe($code['custom_code'])
        ->and($form->properties[1]['content'])->toBe($code['properties'][1]['content']);

    $this->actingAsGuest();
    $this->getJson($publicRoute, ['x-custom-domain' => $domain])
        ->assertOk()
        ->assertJsonPath('custom_code', $code['custom_code'])
        ->assertJsonCount(2, 'properties');
})->with([
    'legacy override without custom code' => [['custom_css']],
    'explicit subscription-scoped custom code grant' => [['custom_css', 'custom_code']],
    'legacy Pro without override' => [null],
    'standard Pro' => [null, 'pro'],
    'AppSumo lifetime without override' => [null, null],
]);
