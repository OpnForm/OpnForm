<?php

use App\Events\Forms\FormSubmissionUpdated;
use App\Events\Forms\FormSubmitted;
use Illuminate\Support\Facades\Event;

it('does not run the integrations again when the form owner edits a submission', function () {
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
        fn (FormSubmissionUpdated $event) => $event->form->is($form) && $event->submissionId === $submission->id
    );
});

it('still runs the integrations when a respondent edits their submission', function () {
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
