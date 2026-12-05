<?php

use App\Models\Forms\FormSubmission;

function updateAnswersForm($test, array $extraProperties = [])
{
    $user = $test->actingAsUser();
    $workspace = $test->createUserWorkspace($user);
    $form = $test->createForm($user, $workspace, [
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

it('changes only the answers sent and keeps the others', function () {
    [$form, $submission] = updateAnswersForm($this);

    $this->putJson(route('open.forms.submissions.update', [
        'form' => $form,
        'submission_id' => $submission->id,
    ]), ['notes' => 'Second'])->assertSuccessful();

    $submission->refresh();
    expect($submission->data)->toMatchArray(['name' => 'Jo', 'email' => 'jo@example.com', 'notes' => 'Second']);
    expect($submission->completion_time)->toBe(42);
});

it('clears an answer sent empty', function () {
    [$form, $submission] = updateAnswersForm($this);

    $this->putJson(route('open.forms.submissions.update', [
        'form' => $form,
        'submission_id' => $submission->id,
    ]), ['notes' => null])->assertSuccessful();

    $submission->refresh();
    expect($submission->data['notes'] ?? null)->toBeNull();
    expect($submission->data)->toMatchArray(['name' => 'Jo', 'email' => 'jo@example.com']);
});

it('still validates the answers sent', function () {
    [$form, $submission] = updateAnswersForm($this);
    $route = route('open.forms.submissions.update', ['form' => $form, 'submission_id' => $submission->id]);

    $this->putJson($route, ['email' => 'not an email'])->assertStatus(422)->assertJsonValidationErrors('email');
    $this->putJson($route, ['name' => ''])->assertStatus(422)->assertJsonValidationErrors('name');

    expect($submission->fresh()->data)->toMatchArray(['name' => 'Jo', 'email' => 'jo@example.com']);
});

it('does not validate answers left out', function () {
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

it('evaluates conditional logic with the stored answers', function () {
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

it('checks permission before validating', function () {
    [$form, $submission] = updateAnswersForm($this);
    $this->actingAs($this->createUser());

    $this->putJson(route('open.forms.submissions.update', [
        'form' => $form,
        'submission_id' => $submission->id,
    ]), ['email' => 'not an email'])->assertForbidden();
});

it('asks no captcha of the form\'s team when they update a submission', function () {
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
