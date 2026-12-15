<?php

use App\Models\Forms\FormSubmission;

beforeEach(function (): void {
    $this->user = $this->createUser();
    $workspace = $this->createUserWorkspace($this->user);
    $this->form = $this->createForm($this->user, $workspace);
    $this->submission = $this->form->submissions()->create([
        'data' => ['a' => 'x'],
        'status' => FormSubmission::STATUS_COMPLETED,
    ]);
});

it('fetches one submission with a forms-read token', function (): void {
    $this->withToken($this->user->createToken('Read forms', ['forms-read'])->plainTextToken)
        ->getJson(route('open.forms.submissions.fetch', [$this->form, $this->submission->id]))
        ->assertOk()
        ->assertJsonPath('id', $this->submission->id)
        ->assertJsonPath('form_id', $this->form->id)
        ->assertJsonPath('data.a', 'x');
});

it('refuses tokens without the forms-read scope', function (string $ability): void {
    $this->withToken($this->user->createToken('Restricted token', [$ability])->plainTextToken)
        ->getJson(route('open.forms.submissions.fetch', [$this->form, $this->submission->id]))
        ->assertForbidden();
})->with(['forms-write', 'manage-integrations']);

it('denies access to another workspace before looking up the submission', function (bool $exists): void {
    $other = $this->createUser();
    $submissionId = $exists ? $this->submission->id : $this->submission->id + 1000;

    $this->withToken($other->createToken('Read forms', ['forms-read'])->plainTextToken)
        ->getJson(route('open.forms.submissions.fetch', [$this->form, $submissionId]))
        ->assertForbidden();
})->with([true, false]);

it('returns not found for a submission outside the requested form', function (): void {
    $otherForm = $this->createForm($this->user, $this->form->workspace);

    $this->withToken($this->user->createToken('Read forms', ['forms-read'])->plainTextToken)
        ->getJson(route('open.forms.submissions.fetch', [$otherForm, $this->submission->id]))
        ->assertNotFound();
});
