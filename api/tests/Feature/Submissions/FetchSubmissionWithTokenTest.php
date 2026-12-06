<?php

use App\Models\Forms\FormSubmission;
use Laravel\Sanctum\Sanctum;

function tokenFetchSubmission($test): array
{
    $user = $test->createUser();
    $workspace = $test->createUserWorkspace($user);
    $form = $test->createForm($user, $workspace);
    $submission = $form->submissions()->create(['data' => ['a' => 'x'], 'status' => FormSubmission::STATUS_COMPLETED]);

    return [$user, $form, $submission];
}

it('fetches one submission with a forms-read token', function () {
    [$user, $form, $submission] = tokenFetchSubmission($this);
    Sanctum::actingAs($user, ['forms-read']);

    $this->getJson(route('open.forms.submissions.fetch', [$form, $submission->id]))
        ->assertSuccessful()
        ->assertJsonPath('id', $submission->id)
        ->assertJsonPath('form_id', $form->id)
        ->assertJsonPath('data.a', 'x');
});

it('refuses a token without forms-read, another user\'s token and another form\'s submission', function () {
    [$user, $form, $submission] = tokenFetchSubmission($this);
    $otherForm = $this->createForm($user, $form->workspace);

    Sanctum::actingAs($user, ['forms-write']);
    $this->getJson(route('open.forms.submissions.fetch', [$form, $submission->id]))->assertForbidden();

    Sanctum::actingAs($this->createUser(), ['forms-read']);
    $this->getJson(route('open.forms.submissions.fetch', [$form, $submission->id]))->assertForbidden();
    $this->getJson(route('open.forms.submissions.fetch', [$form, $submission->id + 1000]))->assertForbidden();

    Sanctum::actingAs($user, ['forms-read']);
    $this->getJson(route('open.forms.submissions.fetch', [$otherForm, $submission->id]))->assertNotFound();
});
