<?php

use App\Models\Forms\FormSubmission;
use App\Service\Storage\FilenameUrlEncoder;
use App\Service\Storage\FileUploadPathService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

it('can update form submission', function (): void {
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->makeForm($user, $workspace);
    $form = $this->createForm($user, $workspace, [
        'closes_at' => \Carbon\Carbon::now()->addDays(1)->toDateTimeString(),
    ]);
    $formData = $this->generateFormSubmissionData($form, ['text' => 'John']);
    $textFieldId = array_keys($formData)[0];
    $updatedFormData = $formData;
    $updatedFormTextValue = 'Updated text';
    $updatedFormData[$textFieldId] = $updatedFormTextValue;
    $this->postJson(route('forms.answer', $form->slug), $formData)
        ->assertSuccessful()
        ->assertJson([
            'type' => 'success',
            'message' => 'Form submission saved.',
        ]);
    $submission = $form->submissions()->first();
    $updateResponse = $this->putJson(route('open.forms.submissions.update', ['form' => $form, 'submission_id' => $submission->id]), $updatedFormData)
        ->assertSuccessful()
        ->assertJson([
            'type' => 'success',
            'message' => 'Record successfully updated.',
        ]);
    $expectedTextString = $updateResponse->json('data')['data'][$textFieldId];
    expect($expectedTextString)->toBe($updatedFormTextValue);
    $updatedSubmission = $form->submissions()->first();
    expect($updatedSubmission->data[$textFieldId])->toBe($updatedFormTextValue);
});

it('cannot update form submission as non admin', function (): void {
    $secondUser = $this->createUser();
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->makeForm($user, $workspace);
    $form = $this->createForm($user, $workspace, [
        'closes_at' => \Carbon\Carbon::now()->addDays(1)->toDateTimeString(),
    ]);
    $formData = $this->generateFormSubmissionData($form, ['text' => 'John']);
    $textFieldId = array_keys($formData)[0];
    $updatedFormData = $formData;
    $updatedFormTextValue = 'Updated text';
    $updatedFormData[$textFieldId] = $updatedFormTextValue;
    $this->postJson(route('forms.answer', $form->slug), $formData)
        ->assertSuccessful()
        ->assertJson([
            'type' => 'success',
            'message' => 'Form submission saved.',
        ]);
    $submission = $form->submissions()->first();
    $this->actingAs($secondUser);
    $updateResponse = $this->putJson(route('open.forms.submissions.update', ['form' => $form, 'submission_id' => $submission->id]), $updatedFormData)
        ->assertStatus(403);
});

it('keeps an existing upload canonical when an edited submission submits its signed URL', function (): void {
    Storage::fake('local');

    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace);
    $fileFieldId = collect($form->properties)->firstWhere('type', 'files')['id'];

    $fileName = 'receipt_550e8400-e29b-41d4-a716-446655440000.png';
    Storage::put(
        FileUploadPathService::getFileUploadPath($form->id, $fileName),
        base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/w8AAgMBAQEAAP8AAAAASUVORK5CYII=', true)
    );

    $submission = $form->submissions()->create([
        'data' => [$fileFieldId => [$fileName]],
        'status' => FormSubmission::STATUS_COMPLETED,
    ]);

    $signedUploadUrl = URL::publicSignedRoute(
        'open.forms.submissions.file',
        [$form->id, FilenameUrlEncoder::encode($fileName)]
    );

    $this->putJson(route('open.forms.submissions.update', [
        'form' => $form,
        'submission_id' => $submission->id,
    ]), [
        $fileFieldId => [$signedUploadUrl],
    ])->assertSuccessful();

    expect($submission->fresh()->data[$fileFieldId])->toBe([$fileName]);
});

it('retains a historical answer when editing another field after an upload replaces it', function (string $key, mixed $original): void {
    $user = $this->actingAsUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'properties' => [
            ['id' => $key, 'type' => 'files', 'name' => 'Upload', 'required' => false],
            ['id' => 'note', 'type' => 'text', 'name' => 'Note'],
        ],
        'removed_properties' => [['id' => $key, 'type' => 'text', 'name' => 'Original']],
    ]);
    $submission = $form->submissions()->create([
        'data' => [$key => $original, 'note' => 'First'],
        'status' => FormSubmission::STATUS_COMPLETED,
    ]);

    $url = route('open.forms.submissions.update', ['form' => $form, 'submission_id' => $submission->id]);
    $this->putJson($url, ['note' => 'Updated'])->assertOk();
    expect($submission->fresh()->data)->toMatchArray([$key => $original, 'note' => 'Updated']);

    $this->putJson($url, ['note' => 'Changed', $key => []])->assertOk();
    expect($submission->fresh()->data[$key] ?? null)->toBeEmpty();
})->with([
    ['old', 'Previous answer'],
    ['old', 'https://example.com/previous'],
    ['old', 'https%3A%2F%2Fexample.com%2Fprevious'],
    ['old', 'https%3A%2F%2Fexample.com%2Fdoc_f18d161e-44a9-4bf8-a334-6ecf847436cf.pdf'],
    ['0', 'https://example.com/previous'],
]);

it('keeps a saved signature and historical text when editing a note in the submission modal', function (string $name, string $previousType, bool $encoded): void {
    $stored = $encoded ? FilenameUrlEncoder::encode('document.pdf') : 'document.pdf';
    Storage::fake('local');
    $user = $this->actingAsUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'properties' => [
            ['id' => '0', 'type' => 'signature', 'name' => 'Signature'],
            ['id' => 'old', 'type' => 'signature', 'name' => 'New signature'],
            ['id' => 'single', 'type' => 'signature', 'name' => 'Reused single upload'],
            ['id' => 'previous', 'type' => 'signature', 'name' => 'Reused upload'],
            ['id' => 'note', 'type' => 'text', 'name' => 'Note'],
        ],
        'removed_properties' => [
            ['id' => 'old', 'type' => 'text', 'name' => 'Original'],
            ['id' => 'single', 'type' => 'files', 'name' => 'Attachment'],
            ['id' => 'previous', 'type' => $previousType, 'name' => 'Uploads', 'file_upload' => true, 'multiple' => true],
        ],
    ]);
    Storage::put(FileUploadPathService::getFileUploadPath($form->id, $name), 'signature');
    $submission = $form->submissions()->create([
        'data' => [0 => $name, 'single' => [$stored], 'previous' => ['a.pdf', 'b.pdf'], 'old' => 'Previous answer', 'note' => 'First'],
        'status' => FormSubmission::STATUS_COMPLETED,
    ]);

    $url = route('open.forms.submissions.update', ['form' => $form, 'submission_id' => $submission->id]);
    \Illuminate\Support\Facades\Event::fake([\App\Events\Forms\FormSubmitted::class]);
    $this->putJson($url, [0 => $name, 'single' => 'document.pdf', 'note' => 'Updated'])->assertOk()
        ->assertJsonPath('data.data.0.0.file_name', $name);
    expect($submission->fresh()->data)->toMatchArray([0 => $name, 'single' => [$stored], 'previous' => ['a.pdf', 'b.pdf'], 'old' => 'Previous answer', 'note' => 'Updated']);
    $event = \Illuminate\Support\Facades\Event::dispatched(\App\Events\Forms\FormSubmitted::class)->sole()[0];
    expect($event->data)->toMatchArray(['single' => [$stored], 'previous' => ['a.pdf', 'b.pdf']])
        ->not->toHaveKey('old');
})->with(['sign_550e8400-e29b-41d4-a716-446655440000.png', 'Paraphe-(1)_550e8400-e29b-41d4-a716-446655440000.pdf'])->with(['files', 'url'])->with([true, false]);

it('keeps an existing URL when enabling file upload on the same field', function (string $link): void {
    Storage::fake('local');
    $user = $this->actingAsUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'properties' => [
            ['id' => 'doc', 'type' => 'url', 'name' => 'Link', 'file_upload' => true],
            ['id' => 'note', 'type' => 'text', 'name' => 'Note'],
        ],
    ]);
    expect(app(\App\Service\Forms\SubmissionFilePathService::class)->fromData($form, ['doc' => $link]))->toBe([]);
    $submission = $form->submissions()->create(['data' => ['doc' => $link, 'note' => 'First']]);
    $this->getJson(route('open.forms.submissions.index', ['form' => $form]))
        ->assertOk()->assertJsonPath('data.0.data.doc', $link);
    $this->putJson(route('open.forms.submissions.update', ['form' => $form, 'submission_id' => $submission->id]), ['note' => 'Updated'])
        ->assertOk()->assertJsonPath('data.data.doc', $link);
    expect($submission->fresh()->data)->toMatchArray(['doc' => $link, 'note' => 'Updated']);
})->with(['https://example.com/doc.pdf', 'example.com', 'www.example.org', 'portal_550e8400-e29b-41d4-a716-446655440000.example.org']);

it('does not restore historical answers on a public field match', function (): void {
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'editable_submissions' => true,
        'database_fields_update' => ['reference'],
        'clear_empty_fields_on_update' => true,
        'properties' => [
            ['id' => 'reference', 'type' => 'text', 'name' => 'Reference'],
            ['id' => 'old', 'type' => 'files', 'name' => 'Attachment'],
        ],
        'removed_properties' => [['id' => 'old', 'type' => 'text', 'name' => 'Previous']],
    ]);
    $form->submissions()->create(['status' => 'completed', 'data' => ['reference' => 'A', 'old' => 'Private note']]);
    $this->actingAsGuest();
    $this->postJson(route('forms.answer', $form->slug), ['reference' => 'A'])->assertSuccessful();
    expect($form->submissions()->sole()->data)->not->toHaveKey('old');
});

it('retains the saved upload after its preview expires on an explicit edit', function (string $type, string $editor, string $name): void {
    Storage::fake('local');
    $user = $this->actingAsBusinessUser();
    $id = '550e8400-e29b-41d4-a716-446655440002';
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'editable_submissions' => true,
        'enable_partial_submissions' => true,
        'properties' => [
            ['id' => $id, 'name' => 'Upload', 'type' => $type, 'file_upload' => true],
            ['id' => 'note', 'name' => 'Note', 'type' => 'text'],
        ],
    ]);
    $path = FileUploadPathService::getFileUploadPath($form->id, $name);
    Storage::put($path, 'original');
    $submission = $form->submissions()->create([
        'public_id' => (string) Str::uuid(),
        'status' => $editor === 'public' ? FormSubmission::STATUS_PARTIAL : FormSubmission::STATUS_COMPLETED,
        'data' => [$id => [$name], 'note' => 'First'],
    ]);

    if ($editor === 'public') {
        $this->actingAsGuest();
        $get = route('forms.fetchSubmission', [$form->slug, $submission->public_id]);
    } else {
        $get = route('open.forms.submissions.fetch', [$form, $submission->id]);
    }
    $attachment = $this->getJson($get)->assertOk()->json("data.$id.0");
    expect($attachment['file_name'])->toBe($name);
    $this->get($attachment['file_url'])->assertOk();
    $this->travel(11)->minutes();
    $this->get($attachment['file_url'])->assertForbidden();

    $answers = [$id => [$attachment['file_name']], 'note' => $editor === 'admin' ? '  Updated  ' : 'Updated'];
    if ($editor === 'public') {
        $answers['submission_id'] = $submission->public_id;
        $url = route('forms.answer', $form->slug);
        $this->postJson($url, ['is_partial' => true, ...$answers])->assertOk();
        expect($submission->fresh()->data[$id])->toBe([$name]);
        $this->postJson($url, $answers)->assertOk();
    } else {
        $this->putJson(route('open.forms.submissions.update', [$form, $submission->id]), $answers)->assertOk();
    }
    expect($form->submissions()->sole()->data)->toMatchArray([$id => [$name], 'note' => 'Updated'])
        ->and($submission->fresh()->status)->toBe(FormSubmission::STATUS_COMPLETED)
        ->and(Storage::get($path))->toBe('original');
})->with(['files', 'url'])->with(['public', 'admin'])->with([
    'report_550e8400-e29b-41d4-a716-446655440000.pdf',
    'legacy.pdf',
    ' rapport.pdf',
    'rapport.pdf ',
    "reçu (client's copy)_550e8400-e29b-41d4-a716-446655440000.pdf",
]);

it('rejects a legacy file name from another submission or field even when the file exists', function (): void {
    Storage::fake('local');
    $user = $this->actingAsBusinessUser();
    $id = '550e8400-e29b-41d4-a716-446655440002';
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'editable_submissions' => true,
        'enable_partial_submissions' => true,
        'properties' => [
            ['id' => $id, 'name' => 'Attachment', 'type' => 'files'],
            ['id' => 'other', 'name' => 'Other', 'type' => 'url', 'file_upload' => true],
        ],
    ]);
    Storage::put(FileUploadPathService::getFileUploadPath($form->id, 'legacy.pdf'), 'original');
    $form->submissions()->create(['data' => [$id => ['legacy.pdf']]]);
    $draft = $form->submissions()->create([
        'public_id' => (string) Str::uuid(),
        'status' => FormSubmission::STATUS_PARTIAL,
        'data' => ['other' => ['legacy.pdf']],
    ]);
    $this->actingAsGuest();
    $url = route('forms.answer', $form->slug);
    $answers = [$id => ['legacy.pdf'], 'submission_id' => $draft->public_id];
    $this->postJson($url, $answers)->assertUnprocessable()->assertJsonValidationErrors("$id.0");
    $this->postJson($url, ['is_partial' => true, ...$answers])->assertOk();
    expect($draft->fresh()->data[$id])->toBe([]);
});

it('includes the legacy signature returned by a public editor without exposing omitted answers', function (bool $encoded): void {
    Storage::fake('local');
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'editable_submissions' => true,
        'properties' => [
            ['id' => 'signed', 'type' => 'signature', 'name' => 'Signature'],
            ['id' => 'omitted', 'type' => 'signature', 'name' => 'Previous uploads'],
            ['id' => 'note', 'type' => 'text', 'name' => 'Note'],
        ],
        'removed_properties' => [['id' => 'omitted', 'type' => 'files', 'name' => 'Uploads']],
    ]);
    $stored = $encoded ? FilenameUrlEncoder::encode('document.pdf') : 'document.pdf';
    Storage::put(FileUploadPathService::getFileUploadPath($form->id, 'document.pdf'), 'signature');
    $submission = $form->submissions()->create([
        'public_id' => (string) Str::uuid(),
        'status' => FormSubmission::STATUS_COMPLETED,
        'data' => ['signed' => $stored, 'omitted' => ['a.pdf', 'b.pdf'], 'note' => 'First'],
    ]);
    $this->actingAsGuest();
    \Illuminate\Support\Facades\Event::fake([\App\Events\Forms\FormSubmitted::class]);
    $this->postJson(route('forms.answer', $form->slug), [
        'submission_id' => $submission->public_id, 'signed' => 'document.pdf', 'note' => 'Updated',
    ])->assertOk();
    expect($submission->fresh()->data)->toMatchArray(['signed' => $stored, 'omitted' => ['a.pdf', 'b.pdf'], 'note' => 'Updated']);
    $event = \Illuminate\Support\Facades\Event::dispatched(\App\Events\Forms\FormSubmitted::class)->sole()[0];
    expect($event->data)->toMatchArray(['signed' => $stored, 'note' => 'Updated'])->not->toHaveKey('omitted');

    $webhook = \App\Integrations\Handlers\AbstractIntegrationHandler::formatWebhookData($form, $event->data);
    $attachment = $webhook['data']['signed']['value']->sole();
    $this->get($attachment['file_url'])->assertOk()->assertDownload('document.pdf');
    expect($attachment['file_name'])->toBe('document.pdf');
    $email = (new \App\Service\Forms\FormSubmissionFormatter($form, $event->data))
        ->outputStringsOnly()->useSignedUrlForFiles()->getFieldsWithValue();
    $this->get($email[0]['value'])->assertOk()->assertDownload('document.pdf');
})->with([false, true]);

it('only creates a signature file for a new image and not a returned name containing a comma', function (string $name, string $parameters): void {
    Storage::fake('local');
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'properties' => [
            ['id' => 'signed', 'type' => 'signature', 'name' => 'Signature'],
            ['id' => 'note', 'type' => 'text', 'name' => 'Note'],
        ],
    ]);
    $path = FileUploadPathService::getFileUploadPath($form->id, $name);
    Storage::put($path, 'original');
    $submission = $form->submissions()->create(['data' => ['signed' => $name, 'note' => 'First']]);
    $url = route('open.forms.submissions.update', ['form' => $form, 'submission_id' => $submission->id]);
    $returned = $this->getJson(route('open.forms.submissions.index', ['form' => $form]))
        ->assertOk()->json('data.0.data.signed.0.file_name');
    expect($returned)->toBe($name);
    foreach (['Second', 'Third'] as $note) {
        $this->putJson($url, ['signed' => $returned, 'note' => $note])->assertOk();
        expect($submission->fresh()->data)->toMatchArray(['signed' => $name, 'note' => $note])
            ->and(Storage::allFiles(dirname($path)))->toBe([$path])
            ->and(Storage::get($path))->toBe('original');
    }

    $image = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';
    $this->putJson($url, ['signed' => 'data:image/png' . $parameters . ';base64,' . $image, 'note' => 'Redrawn'])->assertOk();
    $newName = $submission->fresh()->data['signed'];
    expect($newName)->toStartWith('sign_')
        ->and(Storage::get(FileUploadPathService::getFileUploadPath($form->id, $newName)))->toBe(base64_decode($image));
})->with(['Paraphe,final.png', ' Paraphe.png'])->with(['', ';name=signature.png', ';charset=utf-8;name=signature.png']);

it('keeps the physical name of an escaped upload across edits', function (string $type, string $stored, string $physical): void {
    Storage::fake('local');
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'properties' => [
            ['id' => 'attachment', 'type' => $type, 'name' => 'Attachment'],
            ['id' => 'note', 'type' => 'text', 'name' => 'Note'],
        ],
    ]);
    $path = FileUploadPathService::getFileUploadPath($form->id, $physical);
    Storage::put($path, 'original');
    $submission = $form->submissions()->create([
        'data' => ['attachment' => $type === 'files' ? [$stored] : $stored, 'note' => 'First'],
    ]);
    $read = route('open.forms.submissions.index', ['form' => $form]);
    $write = route('open.forms.submissions.update', ['form' => $form, 'submission_id' => $submission->id]);
    foreach (['Second', 'Third'] as $note) {
        $name = $this->getJson($read)->assertOk()->json('data.0.data.attachment.0.file_name');
        expect($name)->toBe($physical);
        $this->putJson($write, ['attachment' => $type === 'files' ? [$name] : $name, 'note' => $note])->assertOk();
        $row = $submission->fresh();
        expect($row->data['note'])->toBe($note);
        $webhook = \App\Integrations\Handlers\AbstractIntegrationHandler::formatWebhookData($form, $row->data);
        $attachment = $webhook['data']['attachment']['value']->sole();
        expect($attachment['file_name'])->toBe($physical);
        $this->get($attachment['file_url'])->assertOk();
        expect($row->storedFiles()->pluck('path')->all())->toBe([$path]);
    }
})->with(['signature', 'files'])->with([
    'URL encoded' => ['scan%20final.png', 'scan final.png'],
    'form encoded' => ['scan+final.png', 'scan final.png'],
    'literal plus' => ['scan+final.png', 'scan+final.png'],
    'literal escape' => ['scan%20final.png', 'scan%20final.png'],
    'encoded leading space' => ['%20scan.png', ' scan.png'],
]);

it('keeps a UUID-bearing domain after replacing an upload with a plain URL', function (string $previous): void {
    Storage::fake('local');
    $user = $this->actingAsUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'properties' => [
            ['id' => 'doc', 'type' => 'url', 'name' => 'Link'],
            ['id' => 'note', 'type' => 'text', 'name' => 'Note'],
        ],
        'removed_properties' => [['id' => 'doc', 'type' => $previous, 'file_upload' => true, 'name' => 'Upload']],
    ]);
    $link = 'portal_550e8400-e29b-41d4-a716-446655440000.example.org';
    $submission = $form->submissions()->create(['data' => ['doc' => $link, 'note' => 'Original']]);
    $data = $this->getJson(route('open.forms.submissions.index', ['form' => $form]))
        ->assertOk()->assertJsonPath('data.0.data.doc', $link)->json('data.0.data');
    $data['note'] = 'Updated';
    $this->putJson(route('open.forms.submissions.update', ['form' => $form, 'submission_id' => $submission->id]), $data)
        ->assertOk()->assertJsonPath('data.data.doc', $link);
    expect($submission->fresh()->data)->toMatchArray(['doc' => $link, 'note' => 'Updated'])
        ->and($submission->storedFiles()->count())->toBe(0);
})->with(['url', 'files', 'signature']);

it('retains a former domain omitted by a replacement file or signature input', function (string $type, string $domain, string $id, bool $upload): void {
    Storage::fake('local');
    $user = $this->actingAsUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'properties' => [
            ['id' => $id, 'type' => $type, 'name' => 'Attachment'],
            ['id' => 'note', 'type' => 'text', 'name' => 'Note'],
        ],
        'removed_properties' => [['id' => $id, 'type' => 'url', 'file_upload' => $upload, 'name' => 'Old URL']],
    ]);
    $submission = $form->submissions()->create(['data' => [$id => $domain, 'note' => 'First']]);
    $this->getJson(route('open.forms.submissions.index', ['form' => $form]))
        ->assertOk()->assertJsonPath('data.0.data.' . $id, $domain);
    $this->putJson(route('open.forms.submissions.update', ['form' => $form, 'submission_id' => $submission->id]), ['note' => 'Updated'])
        ->assertOk()->assertJsonPath('data.data.' . $id, $domain);
    expect($submission->fresh()->data)->toMatchArray([$id => $domain, 'note' => 'Updated'])
        ->and($submission->storedFiles()->count())->toBe(0);
})->with(['files', 'signature'])->with(['example.test', 'portal_550e8400-e29b-41d4-a716-446655440000.example.org'])->with(['doc', '0'])->with([true, false]);

it('retains an invalid upload key after a direct field type change', function (string $type, string $domain): void {
    Storage::fake('local');
    $user = $this->actingAsUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'properties' => [
            ['id' => 'doc', 'type' => $type, 'name' => 'Attachment'],
            ['id' => 'note', 'type' => 'text', 'name' => 'Note'],
        ],
        'removed_properties' => [],
    ]);
    $submission = $form->submissions()->create(['data' => ['doc' => $domain, 'note' => 'First']]);
    $this->getJson(route('open.forms.submissions.index', ['form' => $form]))
        ->assertOk()->assertJsonPath('data.0.data.doc', $domain);
    $this->putJson(route('open.forms.submissions.update', ['form' => $form, 'submission_id' => $submission->id]), ['note' => 'Updated'])
        ->assertOk()->assertJsonPath('data.data.doc', $domain);
    expect($submission->fresh()->data)->toMatchArray(['doc' => $domain, 'note' => 'Updated'])
        ->and($submission->storedFiles()->count())->toBe(0);
})->with(['files', 'signature'])->with(['https://example.test/ancien.pdf', 'https%3A%2F%2Fexample.test%2Fancien.pdf']);

it('compacts stored file lists before a note-only edit', function ($empty, string $type, bool $reused): void {
    Storage::fake('local');
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'properties' => [
            ['id' => 'doc', 'type' => $type, 'file_upload' => true, 'name' => 'Attachment'],
            ['id' => 'note', 'type' => 'text', 'name' => 'Note'],
        ],
        'removed_properties' => $reused ? [['id' => 'doc', 'type' => 'text', 'name' => 'Old']] : [],
    ]);
    $file = 'report_' . Str::uuid() . '.pdf';
    $path = FileUploadPathService::getFileUploadPath($form->id, $file);
    Storage::put($path, 'original');
    $submission = $form->submissions()->create(['data' => ['doc' => [$empty, $file, $empty], 'note' => 'First']]);
    $read = route('open.forms.submissions.index', ['form' => $form]);
    $files = $this->getJson($read)->assertOk()->json('data.0.data.doc');
    expect(array_is_list($files))->toBeTrue()
        ->and(array_column($files, 'file_name'))->toBe([$file])
        ->and($submission->storedFiles()->pluck('path')->all())->toBe([$path]);
    $this->putJson(route('open.forms.submissions.update', ['form' => $form, 'submission_id' => $submission->id]), [
        'doc' => array_column($files, 'file_name'), 'note' => 'Updated',
    ])->assertOk();
    $this->getJson($read)->assertOk()->assertJsonPath('data.0.data.doc.0.file_name', $file);
    expect($submission->fresh()->data)->toMatchArray(['doc' => [$file], 'note' => 'Updated'])
        ->and(Storage::get($path))->toBe('original');
})->with([null, ''])->with(['files', 'url'])->with([false, true]);

it('retains the single available attachment echoed by a signature input', function (bool $encoded, string $oldType, ?string $missing): void {
    Storage::fake('local');
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'properties' => [
            ['id' => 'doc', 'type' => 'signature', 'name' => 'Signature'],
            ['id' => 'note', 'type' => 'text', 'name' => 'Note'],
        ],
        'removed_properties' => [['id' => 'doc', 'type' => $oldType, 'file_upload' => true, 'name' => 'Attachment']],
    ]);
    $file = 'legacy.pdf';
    $path = FileUploadPathService::getFileUploadPath($form->id, $file);
    Storage::put($path, 'original');
    $old = [$missing, $encoded ? FilenameUrlEncoder::encode($file) : $file, ''];
    $submission = $form->submissions()->create(['data' => ['doc' => $old, 'note' => 'First']]);
    $read = route('open.forms.submissions.index', ['form' => $form]);
    $name = $this->getJson($read)->assertOk()->assertJsonCount(1, 'data.0.data.doc')->json('data.0.data.doc.0.file_name');
    expect($name)->toBe($file);
    $this->putJson(route('open.forms.submissions.update', ['form' => $form, 'submission_id' => $submission->id]), [
        'doc' => $name, 'note' => 'Updated',
    ])->assertOk();
    expect($submission->fresh()->data)->toMatchArray(['doc' => $old, 'note' => 'Updated']);
    $this->getJson($read)->assertOk()->assertJsonPath('data.0.data.doc.0.file_name', $file);
    expect(Storage::get($path))->toBe('original');
})->with([false, true])->with(['files', 'url'])->with([null, 'README']);

it('keeps an available attachment when another historical file is missing', function (string $type): void {
    Storage::fake('local');
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'properties' => [
            ['id' => 'doc', 'type' => $type, 'file_upload' => true, 'name' => 'Upload', 'multiple' => true, 'options' => [['name' => 'Yes'], ['name' => 'No']]],
            ['id' => 'note', 'type' => 'text', 'name' => 'Note'],
        ],
        'removed_properties' => $type === 'multi_select' ? [['id' => 'doc', 'type' => 'files', 'name' => 'Old']] : [],
    ]);
    $file = 'report_' . Str::uuid() . '.pdf';
    $path = FileUploadPathService::getFileUploadPath($form->id, $file);
    Storage::put($path, 'original');
    $submission = $form->submissions()->create(['data' => ['doc' => ['README', $file], 'note' => 'First']]);
    $files = $this->getJson(route('open.forms.submissions.index', ['form' => $form]))
        ->assertOk()->json('data.0.data.doc');
    expect(array_column($files, 'file_name'))->toBe([$file])
        ->and($submission->storedFiles()->pluck('path')->all())->toBe([$path]);
    $this->get($files[0]['file_url'])->assertOk();
    if ($type === 'multi_select') {
        $submission->storedFiles()->delete();
        app(\App\Service\Forms\DeleteFormSubmission::class)->execute($form, $submission->id);
        Storage::assertMissing($path);
        return;
    }
    $this->putJson(route('open.forms.submissions.update', ['form' => $form, 'submission_id' => $submission->id]), [
        'doc' => [$file], 'note' => 'Edited',
    ])->assertOk();
    expect($submission->fresh()->data['doc'])->toBe([$file]);
})->with(['files', 'url', 'multi_select']);

it('checks historical names a bounded number of times per file during editing', function (): void {
    $disk = Storage::fake('local');
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'properties' => [['id' => 'doc', 'type' => 'files', 'name' => 'Upload', 'multiple' => true]],
    ]);
    $names = array_map(fn ($i): string => "logo@{$i}.png", range(1, 10));
    foreach ($names as $name) {
        $disk->put(FileUploadPathService::getFileUploadPath($form->id, $name), 'image');
    }
    $submission = $form->submissions()->create(['data' => ['doc' => $names]]);
    $calls = 0;
    Storage::shouldReceive('exists')->andReturnUsing(function ($path) use ($disk, &$calls): bool {
        $calls++;
        return $disk->exists($path);
    });
    $this->putJson(route('open.forms.submissions.update', ['form' => $form, 'submission_id' => $submission->id]), [
        'doc' => $names,
    ])->assertOk();
    expect($submission->fresh()->data['doc'])->toBe($names)
        ->and($calls)->toBeLessThanOrEqual(10 * count($names));
});

it('recovers registered attachments after a direct change to signature without claiming other answers', function (bool $encoded, ?string $previousType): void {
    Storage::fake('local');
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'properties' => [
            ['id' => 'doc', 'type' => 'files', 'name' => 'Upload', 'multiple' => true],
            ['id' => 'note', 'type' => 'text', 'name' => 'Note'],
        ],
        'removed_properties' => $previousType ? [['id' => 'doc', 'type' => $previousType, 'name' => 'Previous']] : [],
    ]);
    $file = 'legacy.pdf';
    $path = FileUploadPathService::getFileUploadPath($form->id, $file);
    Storage::put($path, 'original');
    $stored = [$encoded ? FilenameUrlEncoder::encode($file) : $file];
    if (!$previousType) {
        array_unshift($stored, 'README');
    }
    $row = $form->submissions()->create(['data' => ['doc' => $stored, 'note' => 'Uploaded']]);
    expect($row->storedFiles()->where('path', $path)->exists())->toBeTrue();
    $form->update(['properties' => [
        ['id' => 'doc', 'type' => 'signature', 'name' => 'Signature'],
        ['id' => 'note', 'type' => 'text', 'name' => 'Note'],
    ]]);
    $other = $form->submissions()->create(['data' => ['doc' => $stored, 'note' => 'Choices']]);
    $rows = $this->getJson(route('open.forms.submissions.index', ['form' => $form]))->assertOk()->json('data');
    $answers = collect($rows)->pluck('data.doc', 'data.note');
    expect(array_column($answers['Uploaded'], 'file_name'))->toBe([$file])
        ->and($answers['Choices'])->toBe($stored)
        ->and($other->storedFiles()->count())->toBe(0);
    $this->get($answers['Uploaded'][0]['file_url'])->assertOk();
    \Illuminate\Support\Facades\Event::fake([\App\Events\Forms\FormSubmitted::class]);
    $this->putJson(route('open.forms.submissions.update', ['form' => $form, 'submission_id' => $row->id]), [
        'doc' => $file, 'note' => 'Edited',
    ])->assertOk();
    expect($row->fresh()->data)->toMatchArray(['doc' => $stored, 'note' => 'Edited']);
    $event = \Illuminate\Support\Facades\Event::dispatched(\App\Events\Forms\FormSubmitted::class)->sole()[0];
    expect($event->data['doc'])->toBe([last($stored)]);

    $integration = $this->createFormIntegration('email', $form->id, [
        'send_to' => $user->email, 'sender_name' => 'OpnForm', 'subject' => 'Test',
        'email_content' => 'New submission', 'include_submission_data' => true,
    ]);
    foreach ([$row, $other] as $source) {
        // Replay only the authorized event fields. The note must stay omitted.
        $data = ['submission_id' => $source->id, 'doc' => $stored];
        $webhook = \App\Integrations\Handlers\AbstractIntegrationHandler::formatWebhookData($form, $data);
        $value = $webhook['data']['doc']['value'];
        $mail = new \App\Notifications\Forms\FormEmailNotification(new \App\Events\Forms\FormSubmitted($form, $data), $integration);
        $html = html_entity_decode($mail->toMail(new \Illuminate\Notifications\AnonymousNotifiable())->render());
        expect($webhook['data'])->not->toHaveKey('note');
        expect($html)->not->toContain('Edited');
        if ($source === $row) {
            $attachment = collect($value)->sole();
            expect($attachment)->toBeArray();
            $this->get($attachment['file_url'])->assertOk();
            expect($html)->toContain('/submissions/file/' . FilenameUrlEncoder::encode($file));
        } else {
            expect($value)->toBe($stored);
            expect($html)->not->toContain('/submissions/file/');
        }
    }
})->with([false, true])->with([null, 'number', 'multi_select']);
