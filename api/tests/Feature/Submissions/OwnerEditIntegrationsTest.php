<?php

use App\Events\Forms\FormSubmissionUpdated;
use App\Events\Forms\FormSubmitted;
use Illuminate\Support\Facades\Event;

it('does not run the integrations again when the form owner edits a submission', function (): void {
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace);
    $formData = $this->generateFormSubmissionData($form, ['text' => 'John']);
    $this->postJson(route('forms.answer', $form->slug), $formData)->assertSuccessful();
    $submission = $form->submissions()->first();

    Event::fake([FormSubmitted::class, FormSubmissionUpdated::class]);
    $textFieldId = array_keys($formData)[0];
    $this->putJson(route('open.forms.submissions.update', [
        'form' => $form,
        'submission_id' => $submission->id,
    ]), [$textFieldId => 'Updated text'])->assertSuccessful();

    Event::assertNotDispatched(FormSubmitted::class);
    Event::assertDispatched(
        FormSubmissionUpdated::class,
        fn (FormSubmissionUpdated $event): bool => $event->form->is($form) && $event->submissionId === $submission->id
    );
});

it('still runs the integrations when a respondent edits their submission', function (): void {
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, ['editable_submissions' => true]);
    $response = $this->postJson(route('forms.answer', $form), $this->generateFormSubmissionData($form))
        ->assertSuccessful();

    Event::fake([FormSubmitted::class, FormSubmissionUpdated::class]);
    $editData = $this->generateFormSubmissionData($form);
    $editData['submission_id'] = $response->json('submission_id');
    $this->postJson(route('forms.answer', $form), $editData)->assertSuccessful();

    Event::assertDispatched(FormSubmitted::class);
    Event::assertNotDispatched(FormSubmissionUpdated::class);
});

it('runs the integrations when the form owner completes a partial submission', function (): void {
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace);
    $formData = $this->generateFormSubmissionData($form, ['text' => 'John']);
    $textFieldId = array_keys($formData)[0];
    $submission = $form->submissions()->create([
        'data' => [$textFieldId => 'John'],
        'status' => \App\Models\Forms\FormSubmission::STATUS_PARTIAL,
    ]);

    Event::fake([FormSubmitted::class, FormSubmissionUpdated::class]);
    $this->putJson(route('open.forms.submissions.update', [
        'form' => $form,
        'submission_id' => $submission->id,
    ]), [$textFieldId => 'John Smith'])->assertSuccessful();

    expect($submission->fresh()->status)->toBe(\App\Models\Forms\FormSubmission::STATUS_COMPLETED);
    Event::assertDispatched(FormSubmitted::class);
    Event::assertNotDispatched(FormSubmissionUpdated::class);
});
