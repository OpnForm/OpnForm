<?php

use App\Models\Forms\FormSubmission;
use App\Service\Storage\FileUploadPathService;
use Illuminate\Database\Eloquent\Casts\Json;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

it('reevaluates conditional prefills and required fields when completing a draft', function (): void {
    $user = $this->actingAsBusinessUser();
    $start = (string) Str::uuid();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'computed_variables' => [['id' => 'cv_start', 'name' => 'Start date', 'formula' => '{'.$start.'}']],
        'properties' => [
            ['id' => $start, 'name' => 'Start', 'type' => 'date'],
            ['id' => 'end', 'name' => 'End', 'type' => 'date', 'with_time' => false],
            [
                'id' => 'note', 'name' => 'Note', 'type' => 'text', 'required' => true, 'prefill' => 'Same day',
                'logic' => [
                    'conditions' => ['value' => [
                        'property_meta' => ['id' => 'end', 'type' => 'date', 'with_time' => true],
                        'operator' => 'equals',
                        'value' => '<span mention-field-id="cv_start">Start date</span>',
                    ]],
                    'actions' => ['hide-block'],
                ],
            ],
        ],
    ]);
    $url = route('forms.answer', $form->slug);
    $data = [$start => '2026-12-24T11:00:00Z', 'end' => '2026-12-24T16:00:00Z', 'cv_start' => '2026-12-25'];

    $hash = $this->postJson($url, $data + ['is_partial' => true])->assertSuccessful()->json('submission_hash');
    $submission = $form->submissions()->sole();
    expect($submission->status)->toBe(FormSubmission::STATUS_PARTIAL)
        ->and($submission->data['note'])->toBe('Same day');

    $data['submission_hash'] = $hash;
    $this->postJson($url, $data + ['is_partial' => true, 'note' => 'Provided'])->assertSuccessful();
    expect($submission->refresh()->data['note'])->toBe('Provided');

    $this->postJson($url, ['end' => '2026-12-25'] + $data)
        ->assertUnprocessable()->assertJsonValidationErrors('note');

    $this->postJson($url, $data)->assertSuccessful();
    expect($submission->refresh()->status)->toBe(FormSubmission::STATUS_COMPLETED)
        ->and($submission->data['note'])->toBe('Same day');
});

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

it('distinguishes a completed draft from an explicit edit or a new answer', function (): void {
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'editable_submissions' => true,
    ]);
    $url = route('forms.answer', $form->slug);
    $answer = $this->generateFormSubmissionData($form);
    $hash = $this->postJson($url, $answer + ['is_partial' => true])
        ->assertSuccessful()->json('submission_hash');
    $this->postJson($url, $answer + ['submission_hash' => $hash])->assertSuccessful();

    $this->postJson($url, $answer + ['submission_hash' => $hash])
        ->assertConflict()
        ->assertJsonPath('code', 'draft_completed');
    $this->postJson($url, $answer + ['submission_id' => $hash])->assertSuccessful();
    expect($form->submissions()->count())->toBe(1);

    $this->postJson($url, $answer)->assertSuccessful();
    expect($form->submissions()->count())->toBe(2);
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

    // Upload a file the way the form does
    $upload = $this->post('/upload-file', [
        'file' => UploadedFile::fake()->createWithContent('test.txt', 'safe content'),
    ])->assertCreated();

    // First partial submission with file
    $formData = $this->generateFormSubmissionData($form);
    $fileFieldId = collect($form->properties)->where('type', 'files')->first()['id'];
    $formData[$fileFieldId] = ['test_' . $upload->json('uuid') . '.txt'];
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

    $signatureFieldId = \Illuminate\Support\Str::uuid()->toString();
    $form->update(['properties' => array_merge($form->properties, [
        ['id' => $signatureFieldId, 'name' => 'Signature', 'type' => 'signature', 'hidden' => false, 'required' => false],
    ])]);

    // Create partial submission with signature
    $formData = $this->generateFormSubmissionData($form);
    $formData[$signatureFieldId] = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='; // Base64 signature data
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

it('ignores a late autosave without moving uploads or reopening the completed draft', function (bool $editable, bool $matchByEmail): void {
    Storage::fake();
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => true,
        'editable_submissions' => $editable,
    ]);

    $targetField = collect($form->properties)->where('name', 'Name')->first();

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

    // The first autosave can arrive without a hash and still match the completed response.
    $latePartialData = $this->generateFormSubmissionData($form, [$targetField['id'] => 'Late partial update']);
    $uuid = '550e8400-e29b-41d4-a716-446655440001';
    $file = 'late_' . $uuid . '.pdf';
    Storage::put(FileUploadPathService::getTmpFileUploadPath($uuid), 'late upload');
    $latePartialData[collect($form->properties)->firstWhere('type', 'files')['id']] = [$file];
    $latePartialData['is_partial'] = true;
    if ($matchByEmail) {
        $email = collect($form->properties)->firstWhere('type', 'email')['id'];
        $form->update(['database_fields_update' => [$email]]);
        $latePartialData[$email] = $completeData[$email];
    } else {
        $latePartialData['submission_hash'] = $submissionHash;
    }

    $this->postJson(route('forms.answer', $form->slug), $latePartialData)
        ->assertSuccessful()
        ->assertJsonPath('submission_hash', $submissionHash);

    Storage::assertExists(FileUploadPathService::getTmpFileUploadPath($uuid));
    Storage::assertMissing(FileUploadPathService::getFileUploadPath($form->id, $file));

    // Verify the completed submission was not overwritten
    expect($form->submissions()->count())->toBe(1);
    $submission->refresh();
    expect($submission->status)->toBe(FormSubmission::STATUS_COMPLETED);
    expect($submission->data[$targetField['id']])->toBe('Complete');
})->with([
    'draft hash' => [false, false],
    'draft hash with edits enabled' => [true, false],
    'email match without a hash' => [false, true],
]);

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

it('rejects a partial submission with a value beyond the field limits', function (array $field, $value): void {
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => true,
    ]);
    $fieldId = \Illuminate\Support\Str::uuid()->toString();
    $form->update(['properties' => [array_merge(['id' => $fieldId, 'name' => 'Limited', 'hidden' => false, 'required' => false], $field)]]);

    $this->postJson(route('forms.answer', $form->slug), [
        $fieldId => $value,
        'is_partial' => true,
    ])->assertStatus(422)->assertJsonValidationErrors([$fieldId]);

    expect(FormSubmission::count())->toBe(0);
})->with([
    'text over its character limit' => [['type' => 'text', 'max_char_limit' => 10], str_repeat('a', 11)],
    'number over its character limit' => [['type' => 'number', 'max_char_limit' => 3], '1000'],
    'scale out of range' => [['type' => 'scale', 'scale_min_value' => 1, 'scale_max_value' => 5, 'scale_step_value' => 1], 99],
    'option that is not offered' => [['type' => 'select', 'select' => ['options' => [['id' => 'One', 'name' => 'One']]]], 'Other'],
]);

it('saves a partial submission with answers that are still being typed', function (): void {
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => true,
    ]);
    $ids = collect(['required', 'email', 'url', 'number', 'phone', 'masked', 'dates', 'multi'])
        ->mapWithKeys(fn ($key): array => [$key => \Illuminate\Support\Str::uuid()->toString()]);
    $form->update(['properties' => [
        ['id' => $ids['required'], 'name' => 'Required', 'type' => 'text', 'required' => true, 'hidden' => false],
        ['id' => $ids['email'], 'name' => 'Email', 'type' => 'email', 'required' => false, 'hidden' => false],
        ['id' => $ids['url'], 'name' => 'Website', 'type' => 'url', 'required' => false, 'hidden' => false],
        ['id' => $ids['number'], 'name' => 'Number', 'type' => 'number', 'required' => false, 'hidden' => false],
        ['id' => $ids['phone'], 'name' => 'Phone', 'type' => 'phone_number', 'required' => false, 'hidden' => false],
        ['id' => $ids['masked'], 'name' => 'Code', 'type' => 'text', 'input_mask' => '999-999', 'required' => false, 'hidden' => false],
        ['id' => $ids['dates'], 'name' => 'Dates', 'type' => 'date', 'date_range' => true, 'required' => false, 'hidden' => false],
        ['id' => $ids['multi'], 'name' => 'Multi', 'type' => 'multi_select', 'min_selection' => 2, 'required' => false, 'hidden' => false,
            'multi_select' => ['options' => [['id' => 'One', 'name' => 'One'], ['id' => 'Two', 'name' => 'Two']]]],
    ]]);

    $this->postJson(route('forms.answer', $form->slug), [
        $ids['email'] => 'john@',
        $ids['url'] => 'https://',
        $ids['number'] => '1.',
        $ids['phone'] => 'CA+1604',
        $ids['masked'] => '12',
        $ids['dates'] => ['2026-01-01', null],
        $ids['multi'] => ['One'],
        'is_partial' => true,
    ])->assertSuccessful();

    $submission = FormSubmission::first();
    expect($submission->status)->toBe(FormSubmission::STATUS_PARTIAL);
    expect($submission->data[$ids['email']])->toBe('john@');
});

it('evaluates computed variables once per set of submission inputs', function (bool $partial): void {
    $user = $this->actingAsBusinessUser();
    $source = (string) Str::uuid();
    $properties = [['id' => $source, 'name' => 'Quantity', 'type' => 'number']];
    for ($i = 0; $i < 12; $i++) {
        $properties[] = [
            'id' => 'note_'.$i, 'name' => 'Note '.$i, 'type' => 'text', 'required' => true, 'prefill' => 'Hidden',
            'logic' => [
                'conditions' => ['value' => [
                    'property_meta' => ['id' => 'cv_total', 'type' => 'computed', 'result_type' => 'number'],
                    'operator' => 'greater_than', 'value' => 10,
                ]],
                'actions' => ['hide-block'],
            ],
        ];
    }
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'properties' => $properties,
        'computed_variables' => [
            ['id' => 'cv_total', 'name' => 'Total', 'formula' => '{cv_amount} + 1'],
            ['id' => 'cv_amount', 'name' => 'Amount', 'formula' => '{'.$source.'} * 2'],
        ],
    ]);

    $variables = $form->getRawOriginal('computed_variables');
    $decodes = 0;
    Json::decodeUsing(function ($value, $assoc) use ($variables, &$decodes): mixed {
        if ($value === $variables) {
            $decodes++;
        }

        return json_decode($value, $assoc);
    });

    try {
        $this->postJson(route('forms.answer', $form->slug), [
            'is_partial' => $partial, $source => 6, 'cv_amount' => 0, 'cv_total' => 0,
        ])->assertSuccessful();
    } finally {
        Json::decodeUsing(null);
    }

    expect($decodes)->toBe($partial ? 1 : 2);
    $data = $form->submissions()->sole()->data;
    expect($data)->toHaveCount(13)->not->toHaveKeys(['cv_amount', 'cv_total'])
        ->and($data['note_11'])->toBe('Hidden');

    $this->postJson(route('forms.answer', $form->slug), [$source => 1, 'cv_total' => 100])
        ->assertUnprocessable()->assertJsonValidationErrors(['note_0', 'note_11']);
})->with([true, false]);
