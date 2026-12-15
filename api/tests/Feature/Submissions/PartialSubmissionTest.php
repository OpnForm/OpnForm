<?php

use App\Models\Forms\FormSubmission;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('can submit form partially and complete it later using submission identifier', function (): void {
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => true
    ]);

    // Initial partial submission
    $formData = $this->generateFormSubmissionData($form, ['text' => 'Initial Text']);
    $formData['is_partial'] = true;

    $partialResponse = $this->postJson(route('forms.answer', $form->slug), $formData)
        ->assertSuccessful()
        ->assertJson([
            'type' => 'success',
        ]);

    $submissionHash = $partialResponse->json('submission_hash');
    expect($submissionHash)->not->toBeEmpty();

    // Complete the submission using the hash
    $completeData = $this->generateFormSubmissionData($form, [
        'text' => 'Complete Text',
        'email' => 'test@example.com'
    ]);
    $completeData['submission_hash'] = $submissionHash;

    $this->postJson(route('forms.answer', $form->slug), $completeData)
        ->assertSuccessful()
        ->assertJson([
            'type' => 'success',
            'message' => 'Form submission saved.',
        ]);

    // Verify final submission state
    $submission = FormSubmission::first();
    expect($submission->status)->toBe(FormSubmission::STATUS_COMPLETED);
    expect($submission->data)->toHaveKey(array_key_first($completeData));
});

it('can update partial submission multiple times', function (): void {
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => true
    ]);
    $targetField = collect($form->properties)->where('name', 'Name')->first();

    // First partial submission
    $formData = $this->generateFormSubmissionData($form, [$targetField['id'] => 'First Draft']);
    $formData['is_partial'] = true;

    $firstResponse = $this->postJson(route('forms.answer', $form->slug), $formData)
        ->assertSuccessful();

    $submissionHash = $firstResponse->json('submission_hash');

    // Second partial update
    $secondData = $this->generateFormSubmissionData($form, [$targetField['id'] => 'Second Draft']);
    $secondData['is_partial'] = true;
    $secondData['submission_hash'] = $submissionHash;

    $this->postJson(route('forms.answer', $form->slug), $secondData)
        ->assertSuccessful();

    // Verify submission was updated
    $submission = FormSubmission::first();
    expect($submission->status)->toBe(FormSubmission::STATUS_PARTIAL);
    expect($submission->data)->toHaveKey(array_key_first($secondData));
    expect($submission->data[array_key_first($secondData)])->toBe('Second Draft');
});

it('rejects a partial submission update from a raw numeric submission id', function (): void {
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => true
    ]);
    $nameField = collect($form->properties)->where('name', 'Name')->first();

    $this->actingAsGuest();

    $victimData = $this->generateFormSubmissionData($form, [
        $nameField['id'] => 'VICTIM_CONFIDENTIAL_DATA',
    ]);
    $victimData['is_partial'] = true;

    $this->postJson(route('forms.answer', $form->slug), $victimData)
        ->assertSuccessful();

    $victimSubmission = $form->submissions()->first();

    $attackData = $this->generateFormSubmissionData($form, [
        $nameField['id'] => 'ATTACKER_POISONED_DATA',
    ]);
    $attackData['is_partial'] = true;
    $attackData['submission_id'] = (string) $victimSubmission->id;

    $this->postJson(route('forms.answer', $form->slug), $attackData)
        ->assertStatus(404);

    expect($form->submissions()->count())->toBe(1);

    $victimSubmission->refresh();
    expect($victimSubmission->data[$nameField['id']])->toBe('VICTIM_CONFIDENTIAL_DATA');
});

it('rejects a completed submission update from a raw numeric submission id in a partial request', function (): void {
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => true
    ]);
    $nameField = collect($form->properties)->where('name', 'Name')->first();

    $this->actingAsGuest();

    $completedData = $this->generateFormSubmissionData($form, [
        $nameField['id'] => 'COMPLETED_ORIGINAL_DATA',
    ]);

    $this->postJson(route('forms.answer', $form->slug), $completedData)
        ->assertSuccessful();

    $completedSubmission = $form->submissions()->first();

    $attackData = $this->generateFormSubmissionData($form, [
        $nameField['id'] => 'ATTACKER_POISONED_DATA',
    ]);
    $attackData['is_partial'] = true;
    $attackData['submission_id'] = (string) $completedSubmission->id;

    $this->postJson(route('forms.answer', $form->slug), $attackData)
        ->assertStatus(404);

    expect($form->submissions()->count())->toBe(1);

    $completedSubmission->refresh();
    expect($completedSubmission->status)->toBe(FormSubmission::STATUS_COMPLETED);
    expect($completedSubmission->data[$nameField['id']])->toBe('COMPLETED_ORIGINAL_DATA');
});

it('calculates stats correctly for partial vs completed submissions', function (): void {
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => true
    ]);

    // Create partial submission
    $partialData = $this->generateFormSubmissionData($form, ['text' => 'Partial']);
    $partialData['is_partial'] = true;
    $this->postJson(route('forms.answer', $form->slug), $partialData);

    // Create completed submission
    $completeData = $this->generateFormSubmissionData($form, ['text' => 'Complete']);
    $this->postJson(route('forms.answer', $form->slug), $completeData);

    // Verify stats
    $form->refresh();
    expect($form->submissions()->where('status', FormSubmission::STATUS_PARTIAL)->count())->toBe(1);
    expect($form->submissions()->where('status', FormSubmission::STATUS_COMPLETED)->count())->toBe(1);
});

it('handles file uploads in partial submissions', function (): void {
    Storage::fake();

    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => true,
        'clear_empty_fields_on_update' => true
    ]);

    // Create a fake file
    $file = UploadedFile::fake()->create('test.pdf', 100);

    // First partial submission with file
    $formData = $this->generateFormSubmissionData($form);
    $fileFieldId = collect($form->properties)->where('type', 'files')->first()['id'];
    $formData[$fileFieldId] = $file;
    $formData['is_partial'] = true;

    $response = $this->postJson(route('forms.answer', $form->slug), $formData)
        ->assertSuccessful();

    $submissionHash = $response->json('submission_hash');

    // Complete the submission
    $completeData = $this->generateFormSubmissionData($form, ['text' => 'Complete']);
    $completeData['submission_hash'] = $submissionHash;

    $this->postJson(route('forms.answer', $form->slug), $completeData)
        ->assertSuccessful();

    // Verify file was preserved
    $submission = FormSubmission::first();
    expect($submission->data)->toHaveKey($fileFieldId);
    $filePath = str_replace('storage/', '', $submission->data[$fileFieldId]);
    expect(Storage::disk('local')->exists($filePath))->toBeTrue();
});

it('handles signature field in partial submissions', function (): void {
    Storage::fake();

    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => true,
        'clear_empty_fields_on_update' => true
    ]);

    // Create partial submission with signature
    $formData = $this->generateFormSubmissionData($form);
    $signatureFieldId = collect($form->properties)->where('type', 'files')->first()['id'];
    $formData[$signatureFieldId] = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAA...'; // Base64 signature data
    $formData['is_partial'] = true;

    $response = $this->postJson(route('forms.answer', $form->slug), $formData)
        ->assertSuccessful();

    $submissionHash = $response->json('submission_hash');

    // Complete the submission
    $completeData = $this->generateFormSubmissionData($form, ['text' => 'Complete']);
    $completeData['submission_hash'] = $submissionHash;

    $this->postJson(route('forms.answer', $form->slug), $completeData)
        ->assertSuccessful();

    // Verify signature was preserved
    $submission = FormSubmission::first();
    expect($submission->data)->toHaveKey($signatureFieldId);
    $filePath = str_replace('storage/', '', $submission->data[$signatureFieldId]);
    expect(Storage::disk('local')->exists($filePath))->toBeTrue();
});

it('requires at least one field with value for partial submission', function (): void {
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => true
    ]);

    // Try to submit with empty data
    $formData = ['is_partial' => true];

    $this->postJson(route('forms.answer', $form->slug), $formData)
        ->assertStatus(422)
        ->assertJson([
            'message' => 'At least one field must have a value for partial submissions.'
        ]);
});

it('submits as completed when partial feature is disabled', function (): void {
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);

    // Create form with partial submissions disabled
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => false
    ]);

    $formData = $this->generateFormSubmissionData($form, ['text' => 'Test']);
    $formData['is_partial'] = true;

    $this->postJson(route('forms.answer', $form->slug), $formData)
        ->assertSuccessful()
        ->assertJson([
            'type' => 'success',
            'message' => 'Form submission saved.',
        ]);

    // Verify submission was saved as completed
    $submission = FormSubmission::first();
    expect($submission->status)->toBe(FormSubmission::STATUS_COMPLETED);
});

it('submits as completed on free tier forms', function (): void {
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);

    // Create free tier form with partial submissions enabled
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => true
    ]);

    $formData = $this->generateFormSubmissionData($form, ['text' => 'Test']);
    $formData['is_partial'] = true;

    $this->postJson(route('forms.answer', $form->slug), $formData)
        ->assertSuccessful()
        ->assertJson([
            'type' => 'success',
            'message' => 'Form submission saved.',
        ]);

    // Verify submission was saved as completed (free tier cannot use partial submissions)
    $submission = FormSubmission::first();
    expect($submission->status)->toBe(FormSubmission::STATUS_COMPLETED);
});

it('submits as completed on pro tier forms - requires business', function (): void {
    $user = $this->actingAsProUser();
    $workspace = $this->createUserWorkspace($user);

    // Pro tier form with partial submissions enabled - but partial requires business
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => true
    ]);

    $formData = $this->generateFormSubmissionData($form, ['text' => 'Test']);
    $formData['is_partial'] = true;

    $this->postJson(route('forms.answer', $form->slug), $formData)
        ->assertSuccessful()
        ->assertJson([
            'type' => 'success',
            'message' => 'Form submission saved.',
        ]);

    // Verify submission was saved as completed (pro tier cannot use partial submissions - needs business)
    $submission = FormSubmission::first();
    expect($submission->status)->toBe(FormSubmission::STATUS_COMPLETED);
});

it('allows partial submissions on business tier forms', function (): void {
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => true
    ]);

    $formData = $this->generateFormSubmissionData($form, ['text' => 'Test']);
    $formData['is_partial'] = true;

    $response = $this->postJson(route('forms.answer', $form->slug), $formData)
        ->assertSuccessful()
        ->assertJson([
            'type' => 'success',
        ]);

    $submissionHash = $response->json('submission_hash');
    expect($submissionHash)->not->toBeEmpty();

    $submission = FormSubmission::first();
    expect($submission->status)->toBe(FormSubmission::STATUS_PARTIAL);
});

it('allows partial submissions on enterprise tier forms', function (): void {
    $user = $this->actingAsEnterpriseUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => true
    ]);

    $formData = $this->generateFormSubmissionData($form, ['text' => 'Test']);
    $formData['is_partial'] = true;

    $response = $this->postJson(route('forms.answer', $form->slug), $formData)
        ->assertSuccessful()
        ->assertJson([
            'type' => 'success',
        ]);

    $submissionHash = $response->json('submission_hash');
    expect($submissionHash)->not->toBeEmpty();

    $submission = FormSubmission::first();
    expect($submission->status)->toBe(FormSubmission::STATUS_PARTIAL);
});

it('cannot revert a completed submission back to partial', function (bool $editable): void {
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => true,
        'editable_submissions' => $editable,
    ]);

    $targetField = collect($form->properties)->where('name', 'Name')->first();

    $this->actingAsGuest();

    // Step 1: Create a partial submission
    $formData = $this->generateFormSubmissionData($form, [$targetField['id'] => 'Initial']);
    $formData['is_partial'] = true;

    $partialResponse = $this->postJson(route('forms.answer', $form->slug), $formData)
        ->assertSuccessful();

    $submissionHash = $partialResponse->json('submission_hash');

    // Step 2: Complete the submission
    $completeData = $this->generateFormSubmissionData($form, [$targetField['id'] => 'Complete']);
    $completeData['submission_hash'] = $submissionHash;

    $this->postJson(route('forms.answer', $form->slug), $completeData)
        ->assertSuccessful();

    // Verify it's completed
    $submission = FormSubmission::first();
    expect($submission->status)->toBe(FormSubmission::STATUS_COMPLETED);
    expect($submission->data[$targetField['id']])->toBe('Complete');

    // Step 3: Try to send another partial submission with the same hash
    $latePartialData = $this->generateFormSubmissionData($form, [$targetField['id'] => 'Late partial update']);
    $latePartialData['is_partial'] = true;
    $latePartialData['submission_hash'] = $submissionHash;

    $this->postJson(route('forms.answer', $form->slug), $latePartialData)
        ->assertSuccessful()
        ->assertJsonPath('already_completed', true)
        ->assertJsonPath('submission_hash', $submissionHash);

    expect($form->submissions()->count())->toBe(1);

    $other = $this->createForm($user, $workspace, ['enable_partial_submissions' => true]);
    $this->postJson(route('forms.answer', $other->slug), $latePartialData)->assertNotFound();
    expect($other->submissions()->count())->toBe(0);

    // Verify the completed submission was not overwritten
    expect($form->submissions()->count())->toBe(1);
    $submission->refresh();
    expect($submission->status)->toBe(FormSubmission::STATUS_COMPLETED);
    expect($submission->data[$targetField['id']])->toBe('Complete');
})->with([false, true]);

it('does not disclose the hash of a completed record matched by an autosave', function (): void {
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'editable_submissions' => true,
    ]);
    $field = collect($form->properties)->firstWhere('name', 'Name')['id'];
    $form->update(['database_fields_update' => [$field]]);
    $this->actingAsGuest();
    $payload = $this->generateFormSubmissionData($form, [$field => 'Match']);
    $this->postJson(route('forms.answer', $form->slug), $payload)->assertSuccessful();

    $this->postJson(route('forms.answer', $form->slug), ['is_partial' => true, $field => 'Match'])
        ->assertSuccessful()->assertJsonPath('already_completed', true)
        ->assertJsonPath('submission_hash', null);
    expect($form->submissions()->sole()->status)->toBe(FormSubmission::STATUS_COMPLETED);
});

it('validates required fields when is_partial sent to form without partial submissions', function (): void {
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => false,
    ]);

    // Make a required field to ensure validation fires
    $properties = $form->properties;
    $properties[0]['required'] = true;
    $form->update(['properties' => $properties]);

    // Send only is_partial with no field data — should be rejected by validation
    $this->postJson(route('forms.answer', $form->slug), [
        'is_partial' => true,
    ])->assertStatus(422);
});

it('validates required fields when is_partial sent on free tier form', function (): void {
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => true,
    ]);

    $properties = $form->properties;
    $properties[0]['required'] = true;
    $form->update(['properties' => $properties]);

    // Free tier cannot use partial submissions, so validation should run
    $this->postJson(route('forms.answer', $form->slug), [
        'is_partial' => true,
    ])->assertStatus(422);
});

it('validates required fields when is_partial is false on partial-enabled form', function (): void {
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => true,
    ]);

    $properties = $form->properties;
    $properties[0]['required'] = true;
    $form->update(['properties' => $properties]);

    // is_partial: false is a completed submission — required fields must be validated
    $this->postJson(route('forms.answer', $form->slug), [
        'is_partial' => false,
    ])->assertStatus(422);
});

it('stores completed submission when is_partial is string false on partial-enabled form', function (): void {
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => true,
    ]);

    $formData = $this->generateFormSubmissionData($form);
    $formData['is_partial'] = 'false';

    $this->postJson(route('forms.answer', $form->slug), $formData)
        ->assertSuccessful();

    $submission = FormSubmission::first();
    expect($submission->status)->toBe(FormSubmission::STATUS_COMPLETED);
});

it('keeps a second tab finalization separate from explicit edits', function (bool $editable): void {
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'editable_submissions' => $editable,
    ]);
    $field = collect($form->properties)->firstWhere('name', 'Name')['id'];
    $this->actingAsGuest();
    $url = route('forms.answer', $form->slug);
    $payload = $this->generateFormSubmissionData($form, [$field => 'First']);
    $hash = $this->postJson($url, $payload + ['is_partial' => true])->assertSuccessful()->json('submission_hash');
    $this->postJson($url, $payload + ['submission_hash' => $hash])->assertSuccessful();
    $payload[$field] = 'Second';
    $this->postJson($url, $payload + ['submission_hash' => $hash])->assertSuccessful();

    $first = $form->submissions()->where('public_id', $hash)->sole();
    expect($first->data[$field])->toBe('First');
    $second = $form->submissions()->where('public_id', '!=', $hash)->sole();
    expect($second->status)->toBe(FormSubmission::STATUS_COMPLETED)
        ->and($second->data[$field])->toBe('Second');

    if ($editable) {
        $payload[$field] = 'Edited';
        $this->postJson($url, $payload + ['submission_id' => $hash, 'submission_hash' => $second->public_id])
            ->assertSuccessful()->assertJsonPath('submission_id', $hash);
        expect($first->refresh()->data[$field])->toBe('Edited')
            ->and($second->refresh()->data[$field])->toBe('Second');
    }
})->with([false, true]);

it('rechecks draft status after another job finishes before the row lock', function (): void {
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), ['enable_partial_submissions' => true]);
    $field = collect($form->properties)->firstWhere('name', 'Name')['id'];
    $draft = $form->submissions()->create(['status' => FormSubmission::STATUS_PARTIAL, 'data' => [$field => 'Draft']]);
    $job = new \App\Jobs\Form\StoreFormSubmissionJob($form, ['submission_id' => $draft->id, $field => 'Second']);
    $job->markDraftCompletion();
    $draft->update(['status' => FormSubmission::STATUS_COMPLETED, 'data' => [$field => 'First']]);
    $job->handle();
    expect($draft->refresh()->data[$field])->toBe('First')
        ->and($job->getSubmissionId())->not->toBe($draft->id)
        ->and($form->submissions()->findOrFail($job->getSubmissionId())->data[$field])->toBe('Second');
});

it('retries each serialized completion without inserting a second answer or undoing edits', function (): void {
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), ['enable_partial_submissions' => true]);
    $field = collect($form->properties)->firstWhere('name', 'Name')['id'];
    $draft = $form->submissions()->create(['status' => FormSubmission::STATUS_PARTIAL, 'data' => [$field => 'Draft']]);
    foreach (['First', 'Second'] as $index => $answer) {
        $job = new \App\Jobs\Form\StoreFormSubmissionJob($form, ['submission_id' => $draft->id, $field => $answer]);
        $job->markDraftCompletion();
        $payload = serialize($job);
        $job->handle();
        $row = $form->submissions()->findOrFail($job->getSubmissionId());
        $row->update(['data' => [$field => 'Edited']]);

        $retry = unserialize($payload);
        $retry->handle();
        expect($form->submissions()->count())->toBe($index + 1)
            ->and($retry->getSubmissionId())->toBe($row->id)
            ->and($row->fresh()->data[$field])->toBe('Edited');
    }
});

it('uses the active draft instead of an obsolete edit link when editing is disabled', function (): void {
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'editable_submissions' => false,
    ]);
    $this->actingAsGuest();
    $url = route('forms.answer', $form->slug);
    $payload = $this->generateFormSubmissionData($form);
    $hash = $this->postJson($url, $payload + ['is_partial' => true])->assertSuccessful()->json('submission_hash');
    $this->postJson($url, $payload + ['submission_hash' => $hash, 'submission_id' => (string) \Illuminate\Support\Str::uuid()])
        ->assertSuccessful();
    expect($form->submissions()->sole()->status)->toBe(FormSubmission::STATUS_COMPLETED);
});

it('can store a queued answer after the already completed draft is deleted', function (): void {
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'editable_submissions' => false,
        'redirect_url' => null,
        'pdf_download_enabled' => false,
    ]);
    $this->actingAsGuest();
    $url = route('forms.answer', $form->slug);
    $payload = $this->generateFormSubmissionData($form);
    $this->postJson($url, $payload)->assertSuccessful();
    $first = $form->submissions()->sole();
    \Illuminate\Support\Facades\Queue::fake();
    $this->postJson($url, $payload + ['submission_hash' => $first->public_id])->assertSuccessful();
    $queued = \Illuminate\Support\Facades\Queue::pushed(\App\Jobs\Form\StoreFormSubmissionJob::class)->sole();
    $first->delete();
    $job = serialize($queued);
    unserialize($job)->handle();
    unserialize($job)->handle();
    expect($form->submissions()->sole()->public_id)->not->toBe($first->public_id);
});

it('matches a different configured record without overwriting the completed draft', function (): void {
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'editable_submissions' => false,
    ]);
    $fields = collect($form->properties);
    $name = $fields->firstWhere('name', 'Name')['id'];
    $email = $fields->firstWhere('type', 'email')['id'];
    $form->update(['database_fields_update' => [$email]]);
    $this->actingAsGuest();
    $url = route('forms.answer', $form->slug);
    $payload = $this->generateFormSubmissionData($form, [$name => 'First', $email => 'first@example.com']);
    $this->postJson($url, $payload)->assertSuccessful();
    $first = $form->submissions()->sole();
    $payload[$email] = 'second@example.com';
    $this->postJson($url, $payload)->assertSuccessful();
    $second = $form->submissions()->whereKeyNot($first->id)->sole();
    $payload[$name] = 'Changed';
    $this->postJson($url, $payload + ['submission_hash' => $first->public_id])->assertSuccessful();
    expect($form->submissions()->count())->toBe(2)
        ->and($first->refresh()->data[$name])->toBe('First')
        ->and($second->refresh()->data[$name])->toBe('Changed');
});

it('resumes a queued draft completion after a field-matched answer changed', function (bool $changeMatch, bool $alreadyCompleted): void {
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), ['enable_partial_submissions' => true]);
    $fields = collect($form->properties);
    $name = $fields->firstWhere('name', 'Name')['id'];
    $email = $fields->firstWhere('type', 'email')['id'];
    $form->update(['database_fields_update' => [$email]]);
    $draft = $form->submissions()->create(['status' => FormSubmission::STATUS_PARTIAL, 'data' => [$email => 'first@example.test']]);
    $matched = $form->submissions()->create(['status' => FormSubmission::STATUS_COMPLETED, 'data' => [$email => 'match@example.test']]);
    $job = new \App\Jobs\Form\StoreFormSubmissionJob($form, [
        'submission_id' => $draft->id, $name => 'Second', $email => 'match@example.test',
    ]);
    $job->markDraftCompletion();
    $payload = serialize($job);
    if ($alreadyCompleted) {
        $draft->update(['status' => FormSubmission::STATUS_COMPLETED]);
    }
    $job->handle();
    expect($matched->refresh()->data[$name])->toBe('Second');
    $matched->update(['data' => [$name => 'Later', $email => $changeMatch ? 'later@example.test' : 'match@example.test']]);
    $retry = unserialize($payload);
    $retry->handle();
    expect($retry->getSubmissionId())->toBe($matched->id)
        ->and($matched->refresh()->data[$name])->toBe('Later')
        ->and($form->submissions()->count())->toBe($alreadyCompleted ? 2 : 1);
})->with([false, true])->with([false, true]);

it('skips empty signatures for partial updates matched by value without a client ID', function (): void {
    $user = $this->actingAsBusinessUser();
    $field = '550e8400-e29b-41d4-a716-446655440002';
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'database_fields_update' => [$field],
        'clear_empty_fields_on_update' => false,
        'properties' => [
            ['id' => $field, 'name' => 'Key', 'type' => 'text'],
            ['id' => 'signed', 'name' => 'Signature', 'type' => 'signature'],
        ],
    ]);
    $this->actingAsGuest();
    $input = ['is_partial' => true, $field => 'Match'];
    $endpoint = route('forms.answer', $form->slug);
    $hash = $this->postJson($endpoint, $input)->assertSuccessful()->json('submission_hash');
    $this->postJson($endpoint, $input + ['signed' => []])->assertSuccessful()->assertJsonPath('submission_hash', $hash);
    expect($form->submissions()->sole()->data)->not->toHaveKey('signed');
});

it('rejects repeated draft saves after autosave is disabled without completing the response', function (): void {
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'editable_submissions' => true,
    ]);
    $this->actingAsGuest();
    $url = route('forms.answer', $form->slug);
    $payload = $this->generateFormSubmissionData($form);
    $hash = $this->postJson($url, $payload + ['is_partial' => true])->assertSuccessful()->json('submission_hash');
    $form->update(['enable_partial_submissions' => false]);
    $payload['submission_hash'] = $hash;
    foreach ([1, 2] as $attempt) {
        $this->postJson($url, $payload + ['is_partial' => true])->assertUnprocessable();
    }
    expect($form->submissions()->sole()->status)->toBe(FormSubmission::STATUS_PARTIAL);

    $this->postJson($url, $payload)->assertSuccessful()->assertJsonPath('submission_id', $hash);
    $this->postJson($url, $payload + ['is_partial' => true])->assertUnprocessable();
    expect($form->submissions()->sole()->status)->toBe(FormSubmission::STATUS_COMPLETED);
});

it('does not finalize an automatic retry with a retired draft hash', function (): void {
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'editable_submissions' => true,
    ]);
    $field = collect($form->properties)->firstWhere('name', 'Name')['id'];
    $this->actingAsGuest();
    $url = route('forms.answer', $form->slug);
    $payload = $this->generateFormSubmissionData($form, [$field => 'First']);
    $hash = $this->postJson($url, $payload + ['is_partial' => true, 'submission_hash' => null])
        ->assertSuccessful()->json('submission_hash');
    $this->postJson($url, $payload + ['submission_hash' => $hash])->assertSuccessful();
    $payload[$field] = 'Second';
    $this->postJson($url, $payload + ['is_partial' => true, 'submission_hash' => $hash])
        ->assertSuccessful()->assertJsonPath('already_completed', true);

    $form->update(['enable_partial_submissions' => false]);
    $this->postJson($url, $payload + ['is_partial' => true, 'submission_hash' => null])
        ->assertUnprocessable();
    expect($form->submissions()->sole()->data[$field])->toBe('First');

    $this->postJson($url, $payload)->assertSuccessful();
    expect($form->submissions()->orderBy('id')->get()->map(fn ($row): string => $row->data[$field])->all())
        ->toBe(['First', 'Second']);
});

it('honours the configured field match before and after a tab retires the draft hash', function (bool $autosave): void {
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'editable_submissions' => true,
    ]);
    $fields = collect($form->properties);
    $name = $fields->firstWhere('name', 'Name')['id'];
    $email = $fields->firstWhere('type', 'email')['id'];
    $form->update(['database_fields_update' => [$email]]);
    $this->actingAsGuest();
    $url = route('forms.answer', $form->slug);
    $payload = $this->generateFormSubmissionData($form, [$name => 'First', $email => 'match@example.com']);
    $hash = $this->postJson($url, $payload + ['is_partial' => true])->assertSuccessful()->json('submission_hash');
    $this->postJson($url, $payload + ['submission_hash' => $hash])->assertSuccessful();
    $completed = $form->submissions()->sole();
    $firstCompletion = $completed->meta['draft_completion_id'];
    $payload[$name] = 'Second';
    if ($autosave) {
        $this->postJson($url, $payload + ['is_partial' => true, 'submission_hash' => $hash])
            ->assertSuccessful()->assertJsonPath('already_completed', true);
        $this->postJson($url, $payload + ['is_partial' => true, 'submission_hash' => null])
            ->assertSuccessful()->assertJsonPath('already_completed', true)->assertJsonPath('submission_hash', null);
    } else {
        $payload['submission_hash'] = $hash;
    }
    expect($completed->refresh()->data[$name])->toBe('First');
    $this->postJson($url, $payload)->assertSuccessful();
    $result = $form->submissions()->sole();
    expect($result->public_id)->toBe($hash)
        ->and($result->data[$name])->toBe('Second')
        ->and($result->meta['draft_completion_id'])->toBe($firstCompletion);
})->with([false, true]);

it('respects clearing preferences when a draft matches an existing answer on completion', function (bool $clear): void {
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'clear_empty_fields_on_update' => $clear,
        'database_fields_update' => ['email'],
        'properties' => [
            ['id' => 'email', 'type' => 'email', 'name' => 'Email'],
            ['id' => 'note', 'type' => 'text', 'name' => 'Note'],
            ['id' => 'amount', 'type' => 'number', 'name' => 'Amount'],
        ],
    ]);
    $draft = $form->submissions()->create(['status' => 'partial', 'data' => ['email' => 'temporary@example.com']]);
    $target = $form->submissions()->create(['status' => 'completed', 'data' => [
        'email' => 'match@example.com', 'note' => 'Keep', 'amount' => 42,
    ]]);
    $job = new \App\Jobs\Form\StoreFormSubmissionJob($form, [
        'submission_id' => $draft->id, 'email' => 'match@example.com', 'note' => null, 'amount' => 0,
    ]);
    $job->markDraftCompletion();
    $job->handle();
    expect($target->refresh()->data['note'] ?? null)->toBe($clear ? null : 'Keep')
        ->and($target->data['amount'])->toBe(0)
        ->and($job->getProcessedData()['note'] ?? null)->toBeNull();
})->with([false, true]);

it('never gives a value match access to the existing answer or its PDF', function (bool $partial): void {
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'editable_submissions' => true,
        'enable_partial_submissions' => true,
        'database_fields_update' => ['email'],
        'clear_empty_fields_on_update' => false,
        'properties' => [
            ['id' => 'email', 'type' => 'email', 'name' => 'Email'],
            ['id' => 'amount', 'type' => 'number', 'name' => 'Amount'],
        ],
    ]);
    $target = $form->submissions()->create([
        'status' => $partial ? 'partial' : 'completed', 'public_id' => (string) Str::uuid(),
        'data' => ['email' => 'match@example.com', 'amount' => $partial ? 'invalid' : 123],
    ]);
    $this->actingAsGuest();
    $this->postJson(route('forms.answer', $form->slug), ['email' => 'match@example.com'])
        ->assertSuccessful()->assertJsonPath('submission_id', null)->assertJsonPath('pdf_download_url', null);
    expect($target->refresh()->data['amount'] ?? null)->toBe($partial ? null : 123);
})->with([false, true]);

it('retries a failed completion event with only the originally submitted values', function (): void {
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true, 'database_fields_update' => ['email'],
        'clear_empty_fields_on_update' => false,
        'properties' => [
            ['id' => 'email', 'type' => 'email', 'name' => 'Email'],
            ['id' => 'note', 'type' => 'text', 'name' => 'Note'],
        ],
    ]);
    $draft = $form->submissions()->create(['status' => 'partial', 'data' => ['email' => 'draft@example.com']]);
    $target = $form->submissions()->create(['status' => 'completed', 'data' => [
        'email' => 'match@example.com', 'note' => 'Private',
    ]]);
    $job = new \App\Jobs\Form\StoreFormSubmissionJob($form, ['submission_id' => $draft->id, 'email' => 'match@example.com']);
    $job->markDraftCompletion();
    $queued = serialize($job);
    $events = [];
    \Illuminate\Support\Facades\Event::listen(\App\Events\Forms\FormSubmitted::class, function ($event) use (&$events): void {
        $events[] = $event->data;
        if (count($events) === 1) {
            throw new \RuntimeException('post-commit failure');
        }
    });
    expect(fn (): null => $job->handle())->toThrow(\RuntimeException::class, 'post-commit failure');
    expect($target->refresh()->data['note'])->toBe('Private');
    $target->update(['data' => ['email' => 'later@example.com', 'note' => 'Later']]);
    unserialize($queued)->handle();
    expect($events)->toHaveCount(2)
        ->and($events[0])->not->toHaveKey('note')
        ->and($events[1])->toBe($events[0]);
    expect($target->refresh()->meta)->not->toHaveKey('pending_completion_events');
});

it('keeps existing generated IDs private on a draft match and treats ordinary text literally', function (bool $clear): void {
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true, 'database_fields_update' => ['email'],
        'clear_empty_fields_on_update' => $clear,
        'properties' => [
            ['id' => 'email', 'type' => 'email', 'name' => 'Email'],
            ['id' => 'note', 'type' => 'text', 'name' => 'Note'],
            ['id' => 'unique', 'type' => 'text', 'name' => 'Unique', 'hidden' => true, 'generates_uuid' => true],
            ['id' => 'ticket', 'type' => 'text', 'name' => 'Ticket', 'hidden' => true, 'generates_auto_increment_id' => true],
        ],
    ]);
    $draft = $form->submissions()->create(['status' => 'partial', 'data' => ['email' => 'draft@example.com']]);
    $uuid = (string) Str::uuid();
    $target = $form->submissions()->create(['status' => 'completed', 'data' => [
        'email' => 'match@example.com', 'note' => 'Private', 'ticket' => '42', 'unique' => $uuid,
    ]]);
    \Illuminate\Support\Facades\Event::fake([\App\Events\Forms\FormSubmitted::class]);
    $literal = '__opnform_auto_increment_id__';
    $job = new \App\Jobs\Form\StoreFormSubmissionJob($form, [
        'submission_id' => $draft->id, 'email' => 'match@example.com', 'note' => $literal,
    ]);
    $job->markDraftCompletion();
    $job->handle();
    $event = \Illuminate\Support\Facades\Event::dispatched(\App\Events\Forms\FormSubmitted::class)->sole()[0];
    expect($target->refresh()->data)->toMatchArray(['ticket' => '42', 'unique' => $uuid, 'note' => $literal])
        ->and($job->getProcessedData())->not->toHaveKey('ticket')->not->toHaveKey('unique')
        ->and($event->data)->toBe($job->getProcessedData())
        ->and($event->meta['matched_submission_fields'])->not->toContain('ticket', 'unique');
})->with([true, false]);

it('accepts a consumed draft alongside an inapplicable edit link but never as an explicit edit', function (bool $editable): void {
    $user = $this->actingAsBusinessUser();
    $email = (string) Str::uuid();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true, 'editable_submissions' => $editable,
        'database_fields_update' => [$email],
        'properties' => [['id' => $email, 'name' => 'Email', 'type' => 'email']],
    ]);
    $this->actingAsGuest();
    $url = route('forms.answer', $form->slug);
    $this->postJson($url, [$email => 'first@example.com'])->assertSuccessful();
    $hash = $this->postJson($url, ['is_partial' => true, $email => 'draft@example.com'])
        ->assertSuccessful()->json('submission_hash');
    $this->postJson($url, ['submission_hash' => $hash, $email => 'first@example.com'])->assertSuccessful();
    $matched = $form->submissions()->sole();
    $other = ['submission_hash' => $hash, 'submission_id' => (string) Str::uuid(), $email => 'second@example.com'];
    $this->postJson($url, ['is_partial' => true] + $other)->assertSuccessful()
        ->assertJsonPath('already_completed', true)->assertJsonPath('submission_hash', $hash);
    $this->postJson($url, $other)->assertStatus($editable ? 404 : 200);
    expect($matched->refresh()->data[$email])->toBe('first@example.com')
        ->and($form->submissions()->count())->toBe($editable ? 1 : 2);
})->with([true, false]);
