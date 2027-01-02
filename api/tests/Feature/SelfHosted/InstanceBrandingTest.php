<?php

use App\Enums\SettingsKey;
use App\Mail\Forms\FormCreationConfirmationMail;
use App\Mail\UserInvitationEmail;
use App\Models\Setting;
use App\Models\UserInvite;
use App\Notifications\ResetPassword;
use App\Service\License\LicenseCheckResult;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config(['app.self_hosted' => true]);
    $this->user = $this->actingAsUser();
    $this->workspace = $this->createUserWorkspace($this->user);
    config(['opnform.admin_emails' => [$this->user->email]]);
    $this->invite = (new UserInvite(['email' => 'guest@example.test', 'token' => 'example']))
        ->setRelation('workspace', $this->workspace);
    $this->branding = [
        'name' => 'Acme Forms',
        'logo_url' => 'https://acme.test/logo.png',
        'hide_docs' => true,
        'hide_templates' => true,
        'brand_emails' => true,
        'hide_email_promotions' => true,
    ];
    $this->enableBranding = function (string $status = 'active', bool $enabled = true): void {
        $this->storeSelfHostedLicense();
        Cache::put('self_hosted_license_check', new LicenseCheckResult($status, ['whitelabel' => $enabled]));
    };
});

it('limits branding to global administrators even for a licensed workspace admin', function (): void {
    ($this->enableBranding)();
    config(['opnform.admin_emails' => []]);
    $this->getJson('/settings/branding')->assertForbidden();
    $this->putJson('/settings/branding', $this->branding)->assertForbidden();
});

it('keeps Cloud unchanged even with stored branding', function (): void {
    ($this->enableBranding)();
    Setting::set(SettingsKey::INSTANCE_BRANDING, $this->branding);
    config(['app.self_hosted' => false]);
    $this->getJson('/settings/branding')->assertNotFound();
    $this->putJson('/settings/branding', [])->assertNotFound();
    $this->getJson('/content/feature-flags')->assertJsonMissingPath('branding');
    $mail = new UserInvitationEmail($this->invite);
    $mail->assertSeeInHtml('on OpnForm');
    $mail->assertHasSubject('You are invited to join Form Testing on OpnForm');
    (new FormCreationConfirmationMail($this->createForm($this->user, $this->workspace)))
        ->assertSeeInHtml('Discord Channel');
});

it('keeps the OAuth consent page consistent with the instance and leaves Cloud unchanged', function (): void {
    ($this->enableBranding)();
    Setting::set(SettingsKey::INSTANCE_BRANDING, $this->branding + ['favicon_url' => 'https://acme.test/icon.png']);
    $renderConsent = fn (): string => view('oauth.authorize', [
        'user' => $this->user,
        'client' => (object) ['id' => 1, 'name' => 'Assistant'],
        'request' => request(),
        'scopes' => [(object) ['description' => config('oauth.scopes.mcp:use')]],
        'authToken' => 'example',
    ])->render();

    expect($renderConsent())
        ->toContain('Authorize Assistant - Acme Forms', 'your Acme Forms account', 'Use Acme Forms MCP features')
        ->toContain('https://acme.test/logo.png', 'https://acme.test/icon.png');

    config(['app.self_hosted' => false]);
    expect($renderConsent())
        ->toContain('Authorize Assistant - OpnForm', 'your OpnForm account', 'Use OpnForm MCP features', '<svg')
        ->not->toContain('Acme Forms', 'https://acme.test');
});

it('blocks reads of saved values and edits without the entitlement', function ($status, $enabled): void {
    if ($status) {
        ($this->enableBranding)($status, $enabled);
    }
    Setting::set(SettingsKey::INSTANCE_BRANDING, $this->branding);
    $this->getJson('/settings/branding')->assertOk()->assertJsonPath('available', false)
        ->assertJsonPath('settings.name', null);
    $this->putJson('/settings/branding', [])->assertForbidden();
    $this->getJson('/content/feature-flags')->assertJsonPath('branding.name', null);
    (new UserInvitationEmail($this->invite))->assertSeeInHtml('on OpnForm');
    expect(Setting::get(SettingsKey::INSTANCE_BRANDING))->toBe($this->branding);
})->with([[null, false], ['expired', true], ['active', false]]);

it('updates public branding immediately, keeps email controls private and resets to defaults', function (string $status): void {
    ($this->enableBranding)($status);
    $this->getJson('/content/feature-flags')->assertJsonPath('branding.name', null);
    $this->putJson('/settings/branding', $this->branding + ['unexpected' => 'ignored'])
        ->assertOk()->assertJsonPath('available', true)->assertJsonPath('settings.brand_emails', true);
    $this->getJson('/content/feature-flags')->assertJsonPath('branding.name', 'Acme Forms')
        ->assertJsonPath('branding.hide_templates', true)
        ->assertJsonPath('branding.hide_docs', true)->assertJsonMissingPath('branding.brand_emails')
        ->assertJsonMissingPath('branding.unexpected');
    $this->putJson('/settings/branding', [])->assertOk()->assertJsonPath('settings.name', null);
    $this->getJson('/content/feature-flags')->assertJsonPath('branding.hide_docs', false)
        ->assertJsonPath('branding.hide_templates', false);
})->with(['active', 'grace']);

it('keeps only the shared logo and favicon when updating older branding settings', function (): void {
    ($this->enableBranding)();
    $settings = $this->branding + [
        'favicon_url' => 'https://acme.test/favicon.png',
        'dark_logo_url' => 'https://acme.test/dark.png',
        'icon_url' => 'https://acme.test/icon.png',
    ];
    Setting::set(SettingsKey::INSTANCE_BRANDING, $settings);
    $this->getJson('/content/feature-flags')->assertJsonMissingPath('branding.dark_logo_url')
        ->assertJsonMissingPath('branding.icon_url');
    $this->putJson('/settings/branding', $settings)->assertOk()
        ->assertJsonPath('settings.logo_url', $settings['logo_url'])
        ->assertJsonPath('settings.favicon_url', $settings['favicon_url']);
    expect(Setting::get(SettingsKey::INSTANCE_BRANDING))->not->toHaveKeys(['dark_logo_url', 'icon_url']);
});

it('restores saved settings when the license is reactivated', function (): void {
    Http::fake(['*/licenses/validate' => Http::response(['valid' => true, 'features' => ['whitelabel' => true]])]);
    $key = ['license_key' => 'lic_local_example'];
    $this->postJson('/settings/license/activate', $key)->assertOk();
    $this->putJson('/settings/branding', $this->branding)->assertOk();
    $this->postJson('/settings/license/deactivate')->assertOk();
    $this->getJson('/content/feature-flags')->assertJsonPath('branding.name', null);
    $this->postJson('/settings/license/activate', $key)->assertOk();
    $this->getJson('/content/feature-flags')->assertJsonPath('branding.name', 'Acme Forms');
});

it('rejects unsafe URLs, multi-line names and non-boolean controls', function (): void {
    ($this->enableBranding)();
    $this->putJson('/settings/branding', [
        'support_url' => 'javascript:example',
        'logo_url' => 'data:text/plain,foo',
        'name' => "One\nTwo",
        'hide_docs' => 'yes',
    ])->assertUnprocessable()->assertJsonValidationErrors(['support_url', 'logo_url', 'name', 'hide_docs']);
});

it('brands both versions of system mail and allows promotions to be hidden independently', function (): void {
    ($this->enableBranding)();
    $this->putJson('/settings/branding', $this->branding)->assertOk();
    $mail = new UserInvitationEmail($this->invite);
    $mail->assertSeeInHtml('https://acme.test/logo.png');
    $mail->assertSeeInText('The Acme Forms Team');
    $mail->assertDontSeeInHtml('OpnForm');
    $mail->assertHasSubject('You are invited to join Form Testing on Acme Forms');
    $password = (new ResetPassword('example'))->toMail($this->user);
    expect($password->subject)->toBe('Reset your Acme Forms password');
    $form = $this->createForm($this->user, $this->workspace);
    (new FormCreationConfirmationMail($form))->assertDontSeeInHtml('Discord');
    $this->putJson('/settings/branding', ['hide_email_promotions' => true])->assertOk();
    (new UserInvitationEmail($this->invite))->assertSeeInHtml('on OpnForm');
    (new FormCreationConfirmationMail($form))->assertDontSeeInText('Discord');
});
