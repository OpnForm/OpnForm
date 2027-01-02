<?php

use App\Models\User;
use App\Models\UserInvite;
use App\Models\Workspace;
use App\Rules\ValidReCaptcha;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Http;

it('can register', function (string $source): void {

    Http::fake([
        ValidReCaptcha::RECAPTCHA_VERIFY_URL => Http::response(['success' => true])
    ]);

    $this->postJson('/register', [
        'name' => 'Test User',
        'email' => 'test@test.app',
        'hear_about_us' => $source,
        'password' => 'Abcd@1234',
        'password_confirmation' => 'Abcd@1234',
        'agree_terms' => true,
        'g-recaptcha-response' => 'test-token', // Mock token for testing
    ])
        ->assertSuccessful()
        ->assertJsonStructure([
            'token',
            'token_type',
            'expires_in',
            'appsumo_license',
            'new_user',
            'user' => [
                'name',
                'email'
            ]
        ]);

    $user = User::where('email', 'test@test.app')->first();
    expect($user)->not->toBeNull();
    expect($user->hear_about_us)->toBe($source);
    expect($user->meta)->toHaveKey('registration_ip');
    expect($user->meta['registration_ip'])->toBe(request()->ip());
})->with(['google', 'ai_assistant']);

it('cannot register with existing email', function (): void {
    User::factory()->create(['email' => 'test@test.app']);

    $this->postJson('/register', [
        'name' => 'Test User',
        'email' => 'test@test.app',
        'password' => 'Abcd@1234',
        'password_confirmation' => 'Abcd@1234',
        'g-recaptcha-response' => 'test-token',
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email']);
});

it('rolls back registration when the AppSumo license token is invalid', function (): void {
    $workspaceCount = Workspace::count();

    $this->withoutExceptionHandling();

    expect(fn (): \Illuminate\Testing\TestResponse => $this->postJson('/register', [
        'name' => 'Test User',
        'email' => 'invalid-license@test.app',
        'hear_about_us' => 'google',
        'password' => 'Abcd@1234',
        'password_confirmation' => 'Abcd@1234',
        'agree_terms' => true,
        'appsumo_license' => 'invalid-license-token',
    ]))->toThrow(DecryptException::class);

    expect(User::where('email', 'invalid-license@test.app')->exists())->toBeFalse()
        ->and(Workspace::count())->toBe($workspaceCount);
});

it('blocks registering a third user on a free self-hosted instance', function (): void {
    config(['app.self_hosted' => true]);
    config(['cashier.key' => null]);

    User::factory()->create(['email' => 'owner@example.com']);
    User::factory()->create(['email' => 'member@example.com']);

    $this->postJson('/register', [
        'name' => 'Third User',
        'email' => 'third@example.com',
        'hear_about_us' => 'google',
        'password' => 'Abcd@1234',
        'password_confirmation' => 'Abcd@1234',
        'g-recaptcha-response' => 'test-token',
    ])
        ->assertStatus(403)
        ->assertJson([
            'message' => 'Enterprise license is required to add more than 2 users to a self-hosted instance.',
        ]);

    expect(User::where('email', 'third@example.com')->exists())->toBeFalse();
});

it('cannot register with disposable email', function (): void {
    Http::fake([
        ValidReCaptcha::RECAPTCHA_VERIFY_URL => Http::response(['success' => true])
    ]);

    // Select random email
    $email = [
        'dumliyupse@gufum.com',
        'kcs79722@zslsz.com',
        'pfizexwxtdifxupdhr@tpwlb.com',
        'qvj86ypqfm@email.edu.pl',
    ][random_int(0, 3)];

    $this->postJson('/register', [
        'name' => 'Test disposable',
        'email' => $email,
        'hear_about_us' => 'google',
        'password' => 'Abcd@1234',
        'password_confirmation' => 'Abcd@1234',
        'agree_terms' => true,
        'g-recaptcha-response' => 'test-token',
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email'])
        ->assertJson([
            'message' => 'Disposable email addresses are not allowed.',
            'errors' => [
                'email' => [
                    'Disposable email addresses are not allowed.',
                ],
            ],
        ]);
});

it('requires hcaptcha token in production', function (): void {
    config(['services.re_captcha.secret_key' => 'test-key']);

    Http::fake([
        ValidReCaptcha::RECAPTCHA_VERIFY_URL => Http::response(['success' => true])
    ]);

    $this->postJson('/register', [
        'name' => 'Test User',
        'email' => 'test@test.app',
        'hear_about_us' => 'google',
        'password' => 'Abcd@1234',
        'password_confirmation' => 'Abcd@1234',
        'agree_terms' => true,
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['g-recaptcha-response']);
});

it('localizes registration validation for account names, password length and terms', function (): void {
    $longPassword = str_repeat('a', 73);

    $this->withHeader('Accept-Language', 'fr')
        ->postJson('/register', [
            'name' => 'Nom <exemple>',
            'email' => 'localized@example.com',
            'hear_about_us' => 'google',
            'password' => $longPassword,
            'password_confirmation' => $longPassword,
            'agree_terms' => false,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.name.0', 'Saisissez un nom sans lien ni code HTML.')
        ->assertJsonPath('errors.password.0', 'Le mot de passe est trop long. Choisissez-en un plus court.')
        ->assertJsonPath('errors.agree_terms.0', 'Veuillez accepter les conditions générales d’utilisation.');
});

it('localizes invalid and expired workspace invitations separately', function (bool $expired, string $message): void {
    $email = 'localized-invite@example.com';
    $token = 'test-workspace-invitation';

    if ($expired) {
        UserInvite::create([
            'email' => $email,
            'role' => User::ROLE_USER,
            'token' => $token,
            'valid_until' => now()->subDay(),
            'workspace_id' => Workspace::factory()->create()->id,
        ]);
    }

    $this->withHeader('Accept-Language', 'fr')
        ->postJson('/register', [
            'name' => 'Test User',
            'email' => $email,
            'hear_about_us' => 'google',
            'password' => 'Abcd@1234',
            'password_confirmation' => 'Abcd@1234',
            'agree_terms' => true,
            'invite_token' => $token,
        ])
        ->assertStatus(400)
        ->assertJsonPath('message', $message);
})->with([
    'invalid' => [false, 'Ce lien d’invitation est invalide.'],
    'expired' => [true, 'Ce lien d’invitation a expiré. Demandez une nouvelle invitation.'],
]);
