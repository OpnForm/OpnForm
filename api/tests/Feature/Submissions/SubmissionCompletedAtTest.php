<?php

use App\Models\Forms\FormSubmission;
use Carbon\Carbon;

afterEach(function (): void {
    Carbon::setTestNow();
});

it('records when a submission is completed', function (): void {
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace);

    Carbon::setTestNow('2026-12-01 08:39:17');
    $this->postJson(route('forms.answer', $form->slug), $this->generateFormSubmissionData($form))
        ->assertSuccessful();

    $submission = FormSubmission::first();
    expect($submission->completed_at->toDateTimeString())->toBe('2026-12-01 08:39:17');

    $this->getJson(route('open.forms.submissions.index', $form))
        ->assertSuccessful()
        ->assertJsonPath('data.0.data.completed_at', '2026-12-01 08:39:17');
});

it('records when a partial submission is completed, not when it was started', function (): void {
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => true
    ]);

    Carbon::setTestNow('2026-12-01 08:00:00');
    $partialData = $this->generateFormSubmissionData($form, ['text' => 'Started']);
    $partialData['is_partial'] = true;
    $submissionHash = $this->postJson(route('forms.answer', $form->slug), $partialData)
        ->assertSuccessful()
        ->json('submission_hash');

    $submission = FormSubmission::first();
    expect($submission->status)->toBe(FormSubmission::STATUS_PARTIAL);
    expect($submission->completed_at)->toBeNull();

    Carbon::setTestNow('2026-12-02 09:30:00');
    $completeData = $this->generateFormSubmissionData($form, ['text' => 'Finished']);
    $completeData['submission_hash'] = $submissionHash;
    $this->postJson(route('forms.answer', $form->slug), $completeData)
        ->assertSuccessful();

    $submission->refresh();
    expect($submission->status)->toBe(FormSubmission::STATUS_COMPLETED);
    expect($submission->created_at->toDateTimeString())->toBe('2026-12-01 08:00:00');
    expect($submission->completed_at->toDateTimeString())->toBe('2026-12-02 09:30:00');
});

it('keeps when a submission was completed when it is edited', function (): void {
    $user = $this->actingAsProUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'editable_submissions' => true
    ]);

    Carbon::setTestNow('2026-12-01 08:39:17');
    $formData = $this->generateFormSubmissionData($form, ['text' => 'First answer']);
    $submissionId = $this->postJson(route('forms.answer', $form->slug), $formData)
        ->assertSuccessful()
        ->json('submission_id');
    $submission = FormSubmission::first();

    // The respondent edits their submission
    Carbon::setTestNow('2026-12-02 10:00:00');
    $editData = $this->generateFormSubmissionData($form, ['text' => 'Edited answer']);
    $editData['submission_id'] = $submissionId;
    $this->postJson(route('forms.answer', $form->slug), $editData)
        ->assertSuccessful();

    // The form owner edits it
    Carbon::setTestNow('2026-12-03 11:00:00');
    $this->putJson(route('open.forms.submissions.update', ['form' => $form, 'submission_id' => $submission->id]), $editData)
        ->assertSuccessful();

    $submission->refresh();
    expect(FormSubmission::count())->toBe(1);
    expect($submission->completed_at->toDateTimeString())->toBe('2026-12-01 08:39:17');
});

it('lists submissions by when they were completed when asked to', function (): void {
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => true
    ]);
    $answer = fn (array $data): \Illuminate\Testing\TestResponse => $this->postJson(route('forms.answer', $form->slug), $data)->assertSuccessful();

    // Completed before completed_at was recorded
    Carbon::setTestNow('2026-12-01 07:00:00');
    $answer($this->generateFormSubmissionData($form, ['text' => 'Older']));
    FormSubmission::query()->update(['completed_at' => null]);

    // Started first, completed last
    Carbon::setTestNow('2026-12-01 08:00:00');
    $partialData = $this->generateFormSubmissionData($form, ['text' => 'Started']);
    $partialData['is_partial'] = true;
    $submissionHash = $answer($partialData)->json('submission_hash');

    Carbon::setTestNow('2026-12-01 09:00:00');
    $answer($this->generateFormSubmissionData($form, ['text' => 'Direct']));

    Carbon::setTestNow('2026-12-01 10:00:00');
    $completeData = $this->generateFormSubmissionData($form, ['text' => 'Finished']);
    $completeData['submission_hash'] = $submissionHash;
    $answer($completeData);

    $createdAtInOrder = fn (string $query): array => collect($this->getJson(route('open.forms.submissions.index', $form) . $query)
        ->assertSuccessful()
        ->json('data'))->map(fn ($submission): string => $submission['data']['created_at'])->all();

    expect($createdAtInOrder('?sort=completed_at'))->toBe(['2026-12-01 08:00:00', '2026-12-01 09:00:00', '2026-12-01 07:00:00']);
    expect($createdAtInOrder(''))->toBe(['2026-12-01 09:00:00', '2026-12-01 08:00:00', '2026-12-01 07:00:00']);
});
