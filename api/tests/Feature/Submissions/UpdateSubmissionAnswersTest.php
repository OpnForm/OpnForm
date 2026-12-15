<?php

use App\Models\Forms\FormSubmission;

function updateAnswersForm($test, array $extraProperties = [], array $formData = [], bool $business = false)
{
    $user = $business ? $test->actingAsBusinessUser() : $test->actingAsUser();
    $workspace = $test->createUserWorkspace($user);
    $form = $test->createForm($user, $workspace, $formData + [
        'properties' => array_merge([
            ['id' => 'name', 'name' => 'Name', 'type' => 'text', 'hidden' => false, 'required' => true],
            ['id' => 'email', 'name' => 'Email', 'type' => 'email', 'hidden' => false, 'required' => true],
            ['id' => 'notes', 'name' => 'Notes', 'type' => 'text', 'hidden' => false, 'required' => false],
        ], $extraProperties),
    ]);
    $submission = $form->submissions()->create([
        'data' => ['name' => 'Jo', 'email' => 'jo@example.com', 'notes' => 'First'],
        'completion_time' => 42,
        'status' => FormSubmission::STATUS_COMPLETED,
    ]);

    return [$form, $submission];
}

it('changes only the answers sent and keeps the others', function (): void {
    [$form, $submission] = updateAnswersForm($this);

    $this->putJson(route('open.forms.submissions.update', [
        'form' => $form,
        'submission_id' => $submission->id,
    ]), ['notes' => 'Second'])->assertSuccessful();

    $submission->refresh();
    expect($submission->data)->toMatchArray(['name' => 'Jo', 'email' => 'jo@example.com', 'notes' => 'Second']);
    expect($submission->completion_time)->toBe(42);
});

it('clears an answer sent empty', function (): void {
    [$form, $submission] = updateAnswersForm($this);

    $this->putJson(route('open.forms.submissions.update', [
        'form' => $form,
        'submission_id' => $submission->id,
    ]), ['notes' => null])->assertSuccessful();

    $submission->refresh();
    expect($submission->data['notes'] ?? null)->toBeNull();
    expect($submission->data)->toMatchArray(['name' => 'Jo', 'email' => 'jo@example.com']);
});

it('still validates the answers sent', function (): void {
    [$form, $submission] = updateAnswersForm($this);
    $route = route('open.forms.submissions.update', ['form' => $form, 'submission_id' => $submission->id]);

    $this->putJson($route, ['email' => 'not an email'])->assertStatus(422)->assertJsonValidationErrors('email');
    $this->putJson($route, ['name' => ''])->assertStatus(422)->assertJsonValidationErrors('name');

    expect($submission->fresh()->data)->toMatchArray(['name' => 'Jo', 'email' => 'jo@example.com']);
});

it('does not validate answers left out', function (): void {
    // A required field added after the submission was made: the stored answers have none.
    [$form, $submission] = updateAnswersForm($this, [
        ['id' => 'phone', 'name' => 'Phone', 'type' => 'text', 'hidden' => false, 'required' => true],
    ]);

    $this->putJson(route('open.forms.submissions.update', [
        'form' => $form,
        'submission_id' => $submission->id,
    ]), ['notes' => 'Second'])->assertSuccessful();

    expect($submission->fresh()->data['notes'])->toBe('Second');
});

it('evaluates conditional logic with the stored answers', function (): void {
    [$form, $submission] = updateAnswersForm($this, [[
        'id' => 'reason',
        'name' => 'Reason',
        'type' => 'text',
        'hidden' => false,
        'required' => false,
        'logic' => [
            'conditions' => [
                'operatorIdentifier' => 'and',
                'children' => [[
                    'value' => [
                        'property_meta' => ['id' => 'notes', 'type' => 'text'],
                        'operator' => 'equals',
                        'value' => 'First',
                    ],
                ]],
            ],
            'actions' => ['require-answer'],
        ],
    ]]);

    $this->putJson(route('open.forms.submissions.update', [
        'form' => $form,
        'submission_id' => $submission->id,
    ]), ['reason' => ''])->assertStatus(422)->assertJsonValidationErrors('reason');
});

it('checks permission before validating', function (): void {
    [$form, $submission] = updateAnswersForm($this);
    $this->actingAs($this->createUser());

    $this->putJson(route('open.forms.submissions.update', [
        'form' => $form,
        'submission_id' => $submission->id,
    ]), ['email' => 'not an email'])->assertForbidden();
});

it('asks no captcha of the form\'s team when they update a submission', function (): void {
    [$form, $submission] = updateAnswersForm($this);
    $form->update(['use_captcha' => true, 'captcha_provider' => 'hcaptcha']);
    $route = route('open.forms.submissions.update', ['form' => $form, 'submission_id' => $submission->id]);

    $this->putJson($route, ['notes' => 'Second'])->assertSuccessful();
    expect($submission->fresh()->data['notes'])->toBe('Second');

    // Respondents still answer the captcha.
    $this->postJson(route('forms.answer', $form->slug), ['name' => 'Al', 'email' => 'al@example.com'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('h-captcha-response');
});

it('checks a draft whole when an update would complete it', function (): void {
    [$form, $submission] = updateAnswersForm($this);
    $submission->update(['data' => ['name' => 'Jo'], 'status' => FormSubmission::STATUS_PARTIAL]);
    $url = route('open.forms.submissions.update', ['form' => $form, 'submission_id' => $submission->id]);

    // The draft still lacks the required email, so adding a note does not complete it
    $this->putJson($url, ['notes' => 'Called back'])->assertStatus(422)->assertJsonValidationErrors('email');
    expect($submission->fresh()->status)->toBe(FormSubmission::STATUS_PARTIAL);

    $this->putJson($url, ['email' => 'jo@example.com'])->assertSuccessful();
    $submission->refresh();
    expect($submission->status)->toBe(FormSubmission::STATUS_COMPLETED)
        ->and($submission->data)->toMatchArray(['name' => 'Jo', 'email' => 'jo@example.com']);
});

it('ignores is_partial in an update, which keeps the answers sent', function (): void {
    [$form, $submission] = updateAnswersForm($this, [], ['enable_partial_submissions' => true], business: true);
    expect($form->workspace->hasFeature('partial_submissions'))->toBeTrue();

    $this->putJson(route('open.forms.submissions.update', [
        'form' => $form,
        'submission_id' => $submission->id,
    ]), ['notes' => 'Second', 'is_partial' => true])->assertSuccessful();

    $submission->refresh();
    expect($submission->data)->toMatchArray(['name' => 'Jo', 'email' => 'jo@example.com', 'notes' => 'Second'])
        ->and($submission->status)->toBe(FormSubmission::STATUS_COMPLETED);
});
