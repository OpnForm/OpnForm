<?php

it('create form with hcaptcha and raise validation issue', function (): void {
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'use_captcha' => true,
        'captcha_provider' => 'hcaptcha',
    ]);

    $this->postJson(route('forms.answer', $form->slug), [])
        ->assertStatus(422)
        ->assertJson([
            'message' => 'Please complete the captcha.',
            'errors' => [
                'h-captcha-response' => [
                    'Please complete the captcha.',
                ],
            ],
        ]);
});

it('create form with recaptcha and raise validation issue', function (): void {
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'use_captcha' => true,
        'captcha_provider' => 'recaptcha',
    ]);

    $this->postJson(route('forms.answer', $form->slug), [])
        ->assertStatus(422)
        ->assertJson([
            'message' => 'Please complete the captcha.',
            'errors' => [
                'g-recaptcha-response' => [
                    'Please complete the captcha.',
                ],
            ],
        ]);
});

it('create form with cap and raise validation issue', function (): void {
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'use_captcha' => true,
        'captcha_provider' => 'cap',
    ]);

    $this->postJson(route('forms.answer', $form->slug), [])
        ->assertStatus(422)
        ->assertJson([
            'message' => 'Please complete the captcha.',
            'errors' => [
                'cap-token' => [
                    'Please complete the captcha.',
                ],
            ],
        ]);
});

it('checks a cap token with the cap server and accepts it once it passes', function (): void {
    config([
        'services.cap.api_endpoint' => 'https://cap.example.com/0123456789/',
        'services.cap.secret_key' => 'sk-test',
    ]);
    \Illuminate\Support\Facades\Http::fake([
        'cap.example.com/0123456789/siteverify' => \Illuminate\Support\Facades\Http::sequence()
            ->push(['success' => true])
            ->push(['success' => false]),
    ]);
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'use_captcha' => true,
        'captcha_provider' => 'cap',
    ]);

    $formData = $this->generateFormSubmissionData($form) + ['cap-token' => '0123456789:abc:def'];

    $this->postJson(route('forms.answer', $form->slug), $formData)
        ->assertSuccessful();
    $this->postJson(route('forms.answer', $form->slug), $formData)
        ->assertStatus(422)
        ->assertJsonPath('errors.cap-token.0', 'Invalid CAPTCHA. Please prove you\'re not a bot.');

    \Illuminate\Support\Facades\Http::assertSent(fn ($request): bool =>
        $request->url() === 'https://cap.example.com/0123456789/siteverify'
        && $request['secret'] === 'sk-test'
        && $request['response'] === '0123456789:abc:def');
});
