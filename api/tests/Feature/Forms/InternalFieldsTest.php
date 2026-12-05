<?php

function internalFieldsForm($test, array $data = [])
{
    $user = $test->actingAsBusinessUser();
    $workspace = $test->createUserWorkspace($user);

    return $test->createForm($user, $workspace, array_merge([
        'editable_submissions' => true,
        'properties' => [
            ['id' => 'name', 'name' => 'Name', 'type' => 'text', 'hidden' => false, 'required' => true],
            ['id' => 'review', 'name' => 'Review status', 'type' => 'text', 'hidden' => true, 'internal' => true],
        ],
    ], $data));
}

it('drops what a respondent sends for an internal field', function () {
    $form = internalFieldsForm($this);

    $this->postJson(route('forms.answer', $form->slug), ['name' => 'Jo', 'review' => 'Approved'])
        ->assertSuccessful();

    expect($form->submissions()->first()->data)->not->toHaveKey('review');
});

it('gives an internal field its default value on a new submission', function () {
    $form = internalFieldsForm($this, ['properties' => [
        ['id' => 'name', 'name' => 'Name', 'type' => 'text', 'hidden' => false, 'required' => true],
        ['id' => 'review', 'name' => 'Review status', 'type' => 'text', 'hidden' => true, 'internal' => true, 'prefill' => 'Pending'],
    ]]);

    $this->postJson(route('forms.answer', $form->slug), ['name' => 'Jo', 'review' => 'Approved'])
        ->assertSuccessful();

    expect($form->submissions()->first()->data['review'])->toBe('Pending');
});

it('lets the form owner write an internal field', function () {
    $form = internalFieldsForm($this);
    $this->postJson(route('forms.answer', $form->slug), ['name' => 'Jo'])->assertSuccessful();
    $submission = $form->submissions()->first();

    $this->putJson(route('open.forms.submissions.update', [
        'form' => $form,
        'submission_id' => $submission->id,
    ]), ['name' => 'Jo', 'review' => 'Approved'])->assertSuccessful();

    expect($submission->fresh()->data['review'])->toBe('Approved');
});

it('keeps an internal field when the respondent edits their submission', function () {
    $form = internalFieldsForm($this);
    $submissionId = $this->postJson(route('forms.answer', $form->slug), ['name' => 'Jo'])
        ->assertSuccessful()
        ->json('submission_id');
    $submission = $form->submissions()->first();
    $submission->update(['data' => array_merge($submission->data, ['review' => 'Approved'])]);

    $this->postJson(route('forms.answer', $form->slug), [
        'submission_id' => $submissionId,
        'name' => 'Joanna',
        'review' => 'Rejected',
    ])->assertSuccessful();

    expect($submission->fresh()->data)->toMatchArray(['name' => 'Joanna', 'review' => 'Approved']);
});

it('does not show internal fields or their answers to respondents', function () {
    $form = internalFieldsForm($this);
    $submissionId = $this->postJson(route('forms.answer', $form->slug), ['name' => 'Jo'])
        ->assertSuccessful()
        ->json('submission_id');
    $submission = $form->submissions()->first();
    $submission->update(['data' => array_merge($submission->data, ['review' => 'Approved'])]);

    $owner = $this->getJson(route('forms.show', $form->slug))->assertOk();
    expect(collect($owner->json('properties'))->pluck('id'))->toContain('review');

    $this->actingAsGuest();
    $guest = $this->getJson(route('forms.show', $form->slug))->assertOk();
    expect(collect($guest->json('properties'))->pluck('id')->all())->toBe(['name']);

    $fetched = $this->getJson(route('forms.fetchSubmission', [$form->slug, $submissionId]))->assertOk();
    expect($fetched->json('data'))->toHaveKey('name')->not->toHaveKey('review');
});
