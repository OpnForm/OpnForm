<?php

use App\Jobs\Form\StoreFormSubmissionJob;
use App\Rules\StorageFile;
use App\Service\Storage\FilenameUrlEncoder;
use App\Service\Storage\FileUploadPathService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

beforeEach(function (): void {
    Storage::fake('local');
    config()->set('app.url', 'http://localhost');
    $user = $this->createUser();
    $workspace = $this->createUserWorkspace($user);
    $this->form = $this->createForm($user, $workspace, [
        'properties' => [['id' => 'attachment', 'name' => 'Attachment', 'type' => 'files']],
    ]);
    $this->fileName = 'cover_550e8400-e29b-41d4-a716-446655440000.png';
    Storage::put('assets/forms/' . $this->fileName, 'shared cover');
});

it('rejects shared asset URLs in anonymous submissions', function (string $kind): void {
    $url = $kind === 'query host'
        ? 'https://attacker.example/' . $this->fileName . '?h=localhost'
        : route('forms.assets.show', $this->fileName);

    $this->assertGuest();
    $this->postJson(route('forms.answer', $this->form->slug), [
        'attachment' => [$url],
    ])->assertUnprocessable()->assertJsonValidationErrors('attachment.0');

    expect(Storage::get('assets/forms/' . $this->fileName))->toBe('shared cover');
    Storage::assertMissing(FileUploadPathService::getFileUploadPath($this->form->id, $this->fileName));
    expect($this->form->submissions()->count())->toBe(0);
})->with(['query host', 'real asset URL']);

it('never moves a shared asset even when the job is invoked without validation', function (string $kind): void {
    $url = $kind === 'query host'
        ? 'https://attacker.example/' . $this->fileName . '?h=localhost'
        : route('forms.assets.show', $this->fileName);

    (new StoreFormSubmissionJob($this->form, ['attachment' => [$url], 'is_partial' => true]))->handle();

    expect(Storage::get('assets/forms/' . $this->fileName))->toBe('shared cover');
    Storage::assertMissing(FileUploadPathService::getFileUploadPath($this->form->id, $this->fileName));
    expect($this->form->submissions()->first()->data['attachment'])->toBe([]);
})->with(['query host', 'real asset URL']);

it('rejects untrusted existing-upload URLs in both validation and storage', function (string $kind): void {
    $path = FileUploadPathService::getFileUploadPath($this->form->id, $this->fileName);
    Storage::put($path, 'existing upload');
    $parameters = [$this->form->id, FilenameUrlEncoder::encode($this->fileName)];
    $url = URL::publicSignedRoute('open.forms.submissions.file', $parameters);

    $url = match ($kind) {
        'unsigned' => strtok($url, '?'),
        'wrong host' => str_replace('http://localhost', 'http://attacker.example', $url),
        'host suffix' => str_replace('http://localhost', 'http://localhost.attacker.example', $url),
        'userinfo' => str_replace('http://localhost', 'http://localhost@attacker.example', $url),
        'wrong port' => str_replace('http://localhost', 'http://localhost:8888', $url),
        'wrong scheme' => str_replace('http://localhost', 'https://localhost', $url),
        'tampered' => $url . '&extra=1',
        'expired' => URL::publicSignedRoute('open.forms.submissions.file', $parameters, now()->subMinute()),
        'other form' => URL::publicSignedRoute('open.forms.submissions.file', [$this->form->id + 1, $parameters[1]]),
        'other route' => URL::publicSignedRoute('forms.assets.show', [$this->fileName]),
        'missing file' => URL::publicSignedRoute('open.forms.submissions.file', [$this->form->id, FilenameUrlEncoder::encode('missing.png')]),
    };

    expect((new StorageFile(1000000, [], $this->form))->passes('attachment', $url))->toBeFalse();
    (new StoreFormSubmissionJob($this->form, ['attachment' => [$url], 'is_partial' => true]))->handle();

    expect($this->form->submissions()->first()->data['attachment'])->toBe([]);
    expect(Storage::get($path))->toBe('existing upload');
    expect(Storage::get('assets/forms/' . $this->fileName))->toBe('shared cover');
})->with(['unsigned', 'wrong host', 'host suffix', 'userinfo', 'wrong port', 'wrong scheme', 'tampered', 'expired', 'other form', 'other route', 'missing file']);

it('retains a valid signed upload without moving or renaming it', function (string $fileName): void {
    $path = FileUploadPathService::getFileUploadPath($this->form->id, $fileName);
    Storage::put($path, 'existing upload');
    $url = URL::publicSignedRoute('open.forms.submissions.file', [
        $this->form->id, FilenameUrlEncoder::encode($fileName),
    ], now()->addMinutes(10));

    expect((new StorageFile(1000000, [], $this->form))->passes('attachment', $url))->toBeTrue();
    (new StoreFormSubmissionJob($this->form, ['attachment' => [$url], 'is_partial' => true]))->handle();

    expect($this->form->submissions()->first()->data['attachment'])->toBe([$fileName]);
    expect(Storage::get($path))->toBe('existing upload');
})->with(['receipt_550e8400-e29b-41d4-a716-446655440000.png', "reçu (client's copy)_550e8400-e29b-41d4-a716-446655440000.pdf"]);

it('still moves a validated temporary upload into the form submissions', function (): void {
    $uuid = '550e8400-e29b-41d4-a716-446655440001';
    $fileName = 'receipt_' . $uuid . '.pdf';
    Storage::put(FileUploadPathService::getTmpFileUploadPath($uuid), 'uploaded PDF');

    expect((new StorageFile(1000000, ['pdf'], $this->form))->passes('attachment', $fileName))->toBeTrue();
    (new StoreFormSubmissionJob($this->form, ['attachment' => [$fileName], 'is_partial' => true]))->handle();

    Storage::assertMissing(FileUploadPathService::getTmpFileUploadPath($uuid));
    expect(Storage::get(FileUploadPathService::getFileUploadPath($this->form->id, $fileName)))->toBe('uploaded PDF');
});

it('copies the configured prefilled file for each anonymous submission', function (bool $multiple): void {
    $url = route('forms.assets.show', $this->fileName);
    $this->form->update(['properties' => [[
        'id' => 'attachment', 'name' => 'Attachment', 'type' => 'files',
        'multiple' => $multiple, 'prefill' => $multiple ? [$url] : $url,
    ]]]);

    $this->assertGuest();
    for ($i = 0; $i < 2; $i++) {
        $this->postJson(route('forms.answer', $this->form->slug), [
            'attachment' => [$url],
        ])->assertSuccessful();
    }

    $names = $this->form->submissions()->get()->map(fn ($submission): string => $submission->data['attachment'][0]);
    expect($names)->toHaveCount(2);
    expect($names->unique())->toHaveCount(2);
    foreach ($names as $name) {
        expect($name)->not->toBe($this->fileName);
        expect(Storage::get(FileUploadPathService::getFileUploadPath($this->form->id, $name)))->toBe('shared cover');
    }
    expect(Storage::get('assets/forms/' . $this->fileName))->toBe('shared cover');
})->with([false, true]);

it('copies configured prefills when the job bypasses request validation', function (): void {
    $url = route('forms.assets.show', $this->fileName);
    $this->form->update(['properties' => [[
        'id' => 'attachment', 'name' => 'Attachment', 'type' => 'files', 'prefill' => [$url],
    ]]]);

    (new StoreFormSubmissionJob($this->form, ['attachment' => [$url], 'is_partial' => true]))->handle();

    $name = $this->form->submissions()->first()->data['attachment'][0];
    expect($name)->not->toBe($this->fileName);
    expect(Storage::get(FileUploadPathService::getFileUploadPath($this->form->id, $name)))->toBe('shared cover');
    expect(Storage::get('assets/forms/' . $this->fileName))->toBe('shared cover');
});

it('does not authorize a prefilled asset from a different field', function (): void {
    $url = route('forms.assets.show', $this->fileName);
    $this->form->update(['properties' => [
        ['id' => 'attachment', 'name' => 'Attachment', 'type' => 'files'],
        ['id' => 'other', 'name' => 'Other file', 'type' => 'files', 'prefill' => [$url]],
    ]]);

    $this->postJson(route('forms.answer', $this->form->slug), [
        'attachment' => [$url],
    ])->assertUnprocessable()->assertJsonValidationErrors('attachment.0');

    (new StoreFormSubmissionJob($this->form, ['attachment' => [$url], 'is_partial' => true]))->handle();
    expect($this->form->submissions()->first()->data['attachment'])->toBe([]);
    expect(Storage::get('assets/forms/' . $this->fileName))->toBe('shared cover');
    Storage::assertMissing(FileUploadPathService::getFileUploadPath($this->form->id, $this->fileName));
});

it('reuses the prefilled copy through partial autosaves and completion', function (): void {
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $url = route('forms.assets.show', $this->fileName);
    $fieldId = '550e8400-e29b-41d4-a716-446655440002';
    $form = $this->createForm($user, $workspace, [
        'enable_partial_submissions' => true,
        'properties' => [['id' => $fieldId, 'name' => 'Attachment', 'type' => 'files', 'prefill' => [$url]]],
    ]);
    $this->actingAsGuest();

    $response = $this->postJson(route('forms.answer', $form->slug), [
        $fieldId => [$url], 'is_partial' => true,
    ])->assertSuccessful();
    $hash = $response->json('submission_hash');
    expect($hash)->not->toBeEmpty();
    $submission = $form->submissions()->first();
    $originalCopy = $submission->data[$fieldId][0];

    foreach ([true, true, false] as $isPartial) {
        $this->postJson(route('forms.answer', $form->slug), [
            $fieldId => [$url], 'is_partial' => $isPartial, 'submission_hash' => $hash,
        ])->assertSuccessful();
        expect($submission->fresh()->data[$fieldId])->toBe([$originalCopy]);
        expect(Storage::allFiles(FileUploadPathService::getFileUploadPath($form->id)))->toHaveCount(1);
    }

    expect($form->submissions()->count())->toBe(1);
    expect($submission->fresh()->status)->toBe(\App\Models\Forms\FormSubmission::STATUS_COMPLETED);
    expect(Storage::get('assets/forms/' . $this->fileName))->toBe('shared cover');
});

it('reuses the prefilled copy when matching an existing submission by field values', function (): void {
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $url = route('forms.assets.show', $this->fileName);
    $form = $this->createForm($user, $workspace, [
        'database_fields_update' => ['email'],
        'properties' => [
            ['id' => 'email', 'name' => 'Email', 'type' => 'email'],
            ['id' => 'attachment', 'name' => 'Attachment', 'type' => 'files', 'prefill' => [$url]],
        ],
    ]);

    for ($i = 0; $i < 3; $i++) {
        (new StoreFormSubmissionJob($form, ['email' => 'respondent@example.test', 'attachment' => [$url]]))->handle();
    }

    expect($form->submissions()->count())->toBe(1);
    expect(Storage::allFiles(FileUploadPathService::getFileUploadPath($form->id)))->toHaveCount(1);
    expect(Storage::get('assets/forms/' . $this->fileName))->toBe('shared cover');
});

it('isolates files when two tabs finish the same draft', function (int $deleted): void {
    $user = $this->actingAsBusinessUser();
    $url = route('forms.assets.show', $this->fileName);
    $id = '550e8400-e29b-41d4-a716-446655440002';
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'properties' => [['id' => $id, 'name' => 'Attachment', 'type' => 'files', 'prefill' => [$url]]],
    ]);
    $this->actingAsGuest();
    $endpoint = route('forms.answer', $form->slug);
    $hash = $this->postJson($endpoint, [$id => [$url], 'is_partial' => true])->assertSuccessful()->json('submission_hash');
    foreach ([1, 2] as $tab) {
        $this->postJson($endpoint, [$id => [$url], 'submission_hash' => $hash])->assertSuccessful();
    }
    $rows = $form->submissions()->orderBy('id')->get();
    expect($rows)->toHaveCount(2);
    $paths = $rows->map(fn ($row): string => FileUploadPathService::getFileUploadPath($form->id, $row->data[$id][0]));
    expect($paths[0])->not->toBe($paths[1]);

    app(\App\Service\Forms\DeleteFormSubmission::class)->execute($form, $rows[$deleted]->id);
    \App\Models\Forms\FormSubmissionFileDeletion::all()->each(
        fn ($entry): null => (new \App\Jobs\Form\DeletePendingSubmissionFile($entry->id))->handle()
    );
    Storage::assertMissing($paths[$deleted]);
    expect(Storage::get($paths[1 - $deleted]))->toBe('shared cover');
})->with([0, 1]);

it('isolates an uploaded file when the second tab has retired the shared hash', function (int $deleted, string $action, string $prefix): void {
    $user = $this->actingAsBusinessUser();
    $id = '550e8400-e29b-41d4-a716-446655440002';
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'editable_submissions' => true,
        'properties' => [['id' => $id, 'name' => 'Attachment', 'type' => 'files']],
    ]);
    $this->actingAsGuest();
    $endpoint = route('forms.answer', $form->slug);
    $uuid = '550e8400-e29b-41d4-a716-446655440001';
    Storage::put(FileUploadPathService::getTmpFileUploadPath($uuid), 'uploaded PDF');
    $answers = [$id => [$prefix . '_' . $uuid . '.pdf']];
    $hash = $this->postJson($endpoint, $answers + ['is_partial' => true])->assertSuccessful()->json('submission_hash');
    $this->postJson($endpoint, $answers + ['submission_hash' => $hash])->assertSuccessful();
    $this->postJson($endpoint, $answers + ['submission_hash' => $hash, 'is_partial' => true])
        ->assertSuccessful()->assertJsonPath('already_completed', true);
    if ($action === 'disabled') {
        $form->update(['enable_partial_submissions' => false]);
        $this->postJson($endpoint, $answers + ['is_partial' => true, 'submission_hash' => null])
            ->assertUnprocessable();
    } elseif ($action === 'saved') {
        $answers['submission_hash'] = $this->postJson($endpoint, $answers + ['is_partial' => true])
            ->assertSuccessful()->json('submission_hash');
    }
    $this->postJson($endpoint, $answers)->assertSuccessful();
    $rows = $form->submissions()->orderBy('id')->get();
    expect($rows)->toHaveCount(2);
    $paths = $rows->map(fn ($row): string => FileUploadPathService::getFileUploadPath($form->id, $row->data[$id][0]));
    expect($paths[0])->not->toBe($paths[1]);
    expect($paths[1])->toEndWith('.pdf');

    app(\App\Service\Forms\DeleteFormSubmission::class)->execute($form, $rows[$deleted]->id);
    \App\Models\Forms\FormSubmissionFileDeletion::all()->each(
        fn ($entry): null => (new \App\Jobs\Form\DeletePendingSubmissionFile($entry->id))->handle()
    );
    Storage::assertMissing($paths[$deleted]);
    expect(Storage::get($paths[1 - $deleted]))->toBe('uploaded PDF');
})->with([0, 1])->with(['direct', 'saved', 'disabled'])->with(['receipt', '文件']);

it('separates the edited answer from the background draft file', function (bool $autosave): void {
    $user = $this->actingAsBusinessUser();
    $id = '550e8400-e29b-41d4-a716-446655440002';
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'editable_submissions' => true,
        'properties' => [['id' => $id, 'name' => 'Attachment', 'type' => 'files']],
    ]);
    $this->actingAsGuest();
    $endpoint = route('forms.answer', $form->slug);
    $edit = $this->postJson($endpoint, [$id => []])->assertSuccessful()->json('submission_id');
    $uuid = '550e8400-e29b-41d4-a716-446655440001';
    Storage::put(FileUploadPathService::getTmpFileUploadPath($uuid), 'upload');
    $answers = [$id => ['receipt_' . $uuid . '.pdf']];
    $hash = $this->postJson($endpoint, $answers + ['is_partial' => true])->assertSuccessful()->json('submission_hash');
    $form->update(['enable_partial_submissions' => $autosave]);
    $this->postJson($endpoint, $answers + ['submission_hash' => $hash, 'submission_id' => $edit])
        ->assertSuccessful()->assertJsonPath('submission_id', $edit);
    $draft = $form->submissions()->where('public_id', $hash)->sole();
    $edited = $form->submissions()->where('public_id', $edit)->sole();
    app(\App\Service\Forms\DeleteFormSubmission::class)->execute($form, $draft->id);
    \App\Models\Forms\FormSubmissionFileDeletion::all()->each(
        fn ($entry): null => (new \App\Jobs\Form\DeletePendingSubmissionFile($entry->id))->handle()
    );
    expect(Storage::get(FileUploadPathService::getFileUploadPath($form->id, $edited->data[$id][0])))->toBe('upload');
})->with([true, false]);

it('does not copy files before declining an autosave matched to a completed submission', function (): void {
    $user = $this->actingAsBusinessUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'database_fields_update' => ['email'],
        'enable_partial_submissions' => true,
        'properties' => [
            ['id' => 'email', 'name' => 'Email', 'type' => 'email'],
            ['id' => 'attachment', 'name' => 'Attachment', 'type' => 'files'],
        ],
    ]);
    $uuid = '550e8400-e29b-41d4-a716-446655440001';
    Storage::put(FileUploadPathService::getTmpFileUploadPath($uuid), 'upload');
    $file = ['attachment' => ['receipt_' . $uuid . '.pdf']];
    (new StoreFormSubmissionJob($form, $file + ['email' => 'first@example.test']))->handle();
    $target = ['email' => 'second@example.test'];
    (new StoreFormSubmissionJob($form, $target))->handle();
    (new StoreFormSubmissionJob($form, $target + $file + ['is_partial' => true]))->handle();
    expect(Storage::allFiles(FileUploadPathService::getFileUploadPath($form->id)))->toHaveCount(1);
    expect($form->submissions()->count())->toBe(2);
});

it('finishes the second draft using its own copy after the original upload was deleted', function (string $type): void {
    $user = $this->actingAsBusinessUser();
    $id = '550e8400-e29b-41d4-a716-446655440002';
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'properties' => [['id' => $id, 'name' => 'Attachment', 'type' => $type]],
    ]);
    $this->actingAsGuest();
    $endpoint = route('forms.answer', $form->slug);
    $uuid = '550e8400-e29b-41d4-a716-446655440001';
    Storage::put(FileUploadPathService::getTmpFileUploadPath($uuid), 'uploaded PDF');
    $name = 'receipt_' . $uuid . '.pdf';
    $answers = [$id => $type === 'files' ? [$name] : $name];
    $this->postJson($endpoint, $answers)->assertSuccessful();
    $original = $form->submissions()->sole();
    $hash = $this->postJson($endpoint, $answers + ['is_partial' => true])->assertSuccessful()->json('submission_hash');
    $draft = $form->submissions()->where('public_id', $hash)->sole();
    $copy = ((array) $draft->data[$id])[0];
    expect($copy)->not->toBe($name);

    app(\App\Service\Forms\DeleteFormSubmission::class)->execute($form, $original->id);
    \App\Models\Forms\FormSubmissionFileDeletion::all()->each(
        fn ($entry): null => (new \App\Jobs\Form\DeletePendingSubmissionFile($entry->id))->handle()
    );
    Storage::assertMissing(FileUploadPathService::getFileUploadPath($form->id, $name));
    if ($type === 'files') {
        $this->postJson($endpoint, $answers)->assertUnprocessable();
    }
    $this->postJson($endpoint, $answers + ['submission_hash' => $hash, 'is_partial' => true])->assertSuccessful();
    $this->postJson($endpoint, $answers + ['submission_hash' => $hash])->assertSuccessful();
    expect($draft->fresh()->data[$id])->toBe($type === 'files' ? [$copy] : $copy);
    expect(Storage::get(FileUploadPathService::getFileUploadPath($form->id, $copy)))->toBe('uploaded PDF');
})->with(['files', 'signature']);

it('retains the prefilled copy when the next save also imports another upload', function (bool $uploadFirst): void {
    $user = $this->actingAsBusinessUser();
    $url = route('forms.assets.show', $this->fileName);
    $cover = '550e8400-e29b-41d4-a716-446655440002';
    $file = '550e8400-e29b-41d4-a716-446655440003';
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'properties' => [
            ['id' => $cover, 'name' => 'Cover', 'type' => 'files', 'prefill' => [$url]],
            ['id' => $file, 'name' => 'Document', 'type' => 'files'],
        ],
    ]);
    $this->actingAsGuest();
    $endpoint = route('forms.answer', $form->slug);
    $uuid = '550e8400-e29b-41d4-a716-446655440001';
    Storage::put(FileUploadPathService::getTmpFileUploadPath($uuid), 'uploaded PDF');
    $document = [$file => ['receipt_' . $uuid . '.pdf']];
    $this->postJson($endpoint, $document)->assertSuccessful();
    $prefill = [$cover => [$url]];
    $hash = $this->postJson($endpoint, $prefill + ['is_partial' => true])->assertSuccessful()->json('submission_hash');
    $draft = $form->submissions()->where('public_id', $hash)->sole();
    $both = $uploadFirst ? $document + $prefill : $prefill + $document;
    foreach ([true, false] as $partial) {
        $this->postJson($endpoint, $both + ['submission_hash' => $hash, 'is_partial' => $partial])->assertSuccessful();
        expect($draft->fresh()->data[$cover])->toBe($draft->data[$cover]);
        expect(Storage::allFiles(FileUploadPathService::getFileUploadPath($form->id)))->toHaveCount(3);
    }
})->with([true, false]);

it('completes the same editable draft after disabling further autosaves', function (string $identifier): void {
    $user = $this->actingAsBusinessUser();
    $id = '550e8400-e29b-41d4-a716-446655440002';
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'editable_submissions' => true,
        'properties' => [['id' => $id, 'name' => 'Document', 'type' => 'files']],
    ]);
    $this->actingAsGuest();
    $endpoint = route('forms.answer', $form->slug);
    $uuid = '550e8400-e29b-41d4-a716-446655440001';
    $name = 'document_' . $uuid . '.pdf';
    Storage::put(FileUploadPathService::getTmpFileUploadPath($uuid), 'document');
    $hash = $this->postJson($endpoint, [$id => [$name], 'is_partial' => true])->assertSuccessful()->json('submission_hash');
    $form->update(['enable_partial_submissions' => false]);
    $url = $this->getJson(route('forms.fetchSubmission', ['form' => $form->slug, 'submission_id' => $hash]))
        ->assertOk()->json("data.$id.0.file_url");
    $this->postJson($endpoint, [$id => [$url], $identifier => $hash])->assertSuccessful();

    $row = $form->submissions()->sole();
    expect($row->public_id)->toBe($hash)
        ->and($row->status)->toBe('completed')
        ->and($row->data[$id])->toBe([$name]);
    expect(Storage::get(FileUploadPathService::getFileUploadPath($form->id, $name)))->toBe('document');
})->with(['submission_id', 'submission_hash']);

it('isolates an upload whose previous owner has already queued its deletion', function (): void {
    $file = 'receipt_550e8400-e29b-41d4-a716-446655440001.pdf';
    $path = FileUploadPathService::getFileUploadPath($this->form->id, $file);
    Storage::put($path, 'existing upload');
    $deletion = \App\Models\Forms\FormSubmissionFileDeletion::create(['path' => $path]);

    (new StoreFormSubmissionJob($this->form, ['attachment' => [$file]]))->handle();
    $saved = $this->form->submissions()->sole()->data['attachment'][0];
    (new \App\Jobs\Form\DeletePendingSubmissionFile($deletion->id))->handle();

    Storage::assertMissing($path);
    expect(Storage::get(FileUploadPathService::getFileUploadPath($this->form->id, $saved)))->toBe('existing upload');
});

it('matches the final email after an intermediate draft unless editing explicitly', function (bool $edit): void {
    $user = $this->actingAsBusinessUser();
    $file = '550e8400-e29b-41d4-a716-446655440002';
    $email = '550e8400-e29b-41d4-a716-446655440003';
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'editable_submissions' => true,
        'database_fields_update' => [$email],
        'properties' => [
            ['id' => $email, 'name' => 'Email', 'type' => 'email'],
            ['id' => $file, 'name' => 'Attachment', 'type' => 'files'],
        ],
    ]);
    $this->actingAsGuest();
    $url = route('forms.answer', $form->slug);
    $answer = [$email => 'match@example.com'];
    $first = $this->postJson($url, $answer)->assertSuccessful()->json('submission_id');
    $this->postJson($url, $answer + ['is_partial' => true])->assertSuccessful()
        ->assertJsonPath('already_completed', true)->assertJsonPath('submission_hash', null);
    $uuid = '550e8400-e29b-41d4-a716-446655440001';
    Storage::put(FileUploadPathService::getTmpFileUploadPath($uuid), 'uploaded PDF');
    $answer[$file] = ['receipt_' . $uuid . '.pdf'];
    $hash = $this->postJson($url, [$email => 'temporary@example.com', 'is_partial' => true] + $answer)
        ->assertSuccessful()->json('submission_hash');
    expect($hash)->not->toBeEmpty();
    $answer[$edit ? 'submission_id' : 'submission_hash'] = $hash;
    $this->postJson($url, $answer)->assertSuccessful()->assertJsonPath('submission_id', $edit ? $hash : null);
    expect($form->submissions()->count())->toBe($edit ? 2 : 1);
    $target = $form->submissions()->where('public_id', $edit ? $hash : $first)->sole();
    \App\Models\Forms\FormSubmissionFileDeletion::all()->each(
        fn ($entry): null => (new \App\Jobs\Form\DeletePendingSubmissionFile($entry->id))->handle()
    );
    expect(Storage::get(FileUploadPathService::getFileUploadPath($form->id, $target->data[$file][0])))->toBe('uploaded PDF');
})->with([false, true]);

it('keeps draft files available to a second tab even if the first drops them', function (bool $queued, bool $shared, bool $keep): void {
    $user = $this->actingAsBusinessUser();
    $file = '550e8400-e29b-41d4-a716-446655440002';
    $email = '550e8400-e29b-41d4-a716-446655440003';
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'editable_submissions' => true,
        'database_fields_update' => [$email],
        'properties' => [
            ['id' => $email, 'name' => 'Email', 'type' => 'email'],
            ['id' => $file, 'name' => 'Attachment', 'type' => 'files'],
        ],
    ]);
    $this->actingAsGuest();
    $url = route('forms.answer', $form->slug);
    $name = 'report_550e8400-e29b-41d4-a716-446655440001.pdf';
    $path = FileUploadPathService::getFileUploadPath($form->id, $name);
    Storage::put($path, 'shared PDF');
    $data = [$file => [$name], $email => 'match@example.com'];
    $matched = $form->submissions()->create(['data' => $shared ? $data : [$email => $data[$email]], 'status' => 'completed', 'public_id' => (string) Str::uuid()]);
    $draft = $form->submissions()->create([
        'data' => [$email => 'temporary@example.com'] + $data, 'status' => 'partial', 'public_id' => (string) Str::uuid(),
    ]);
    $second = [$email => 'second@example.com'] + $data;
    $job = new StoreFormSubmissionJob($form, ['submission_id' => $draft->id] + $second);
    $job->markDraftCompletion();
    $this->postJson($url, ['submission_hash' => $draft->public_id, $file => $keep ? [$name] : []] + $data)->assertSuccessful();
    \App\Models\Forms\FormSubmissionFileDeletion::all()->each(
        fn ($entry): null => (new \App\Jobs\Form\DeletePendingSubmissionFile($entry->id))->handle()
    );
    expect(Storage::get($path))->toBe('shared PDF');
    $second['submission_hash'] = $draft->public_id;
    $this->postJson($url, ['is_partial' => true] + $second)->assertSuccessful()
        ->assertJsonPath('already_completed', true)->assertJsonPath('submission_hash', $draft->public_id);
    $this->postJson($url, ['submission_id' => $draft->public_id] + $data)->assertNotFound();
    if ($queued) {
        $job->handle();
    } else {
        $this->postJson($url, $second)->assertSuccessful();
    }
    expect($form->submissions()->count())->toBe(2)
        ->and($matched->refresh()->data[$email])->toBe('match@example.com');
    $other = $form->submissions()->whereKeyNot($matched->id)->sole();
    expect($other->data[$email])->toBe('second@example.com')
        ->and($other->data[$file][0])->not->toBe($name);
})->with([false, true])->with([false, true])->with([false, true]);

it('retains a file found only in an earlier version of an unregistered draft for a queued tab', function (): void {
    $user = $this->actingAsBusinessUser();
    $file = '550e8400-e29b-41d4-a716-446655440002';
    $email = '550e8400-e29b-41d4-a716-446655440003';
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'database_fields_update' => [$email],
        'properties' => [
            ['id' => $email, 'name' => 'Email', 'type' => 'email'],
            ['id' => $file, 'name' => 'Attachment', 'type' => 'files'],
        ],
    ]);
    $name = 'report_550e8400-e29b-41d4-a716-446655440001.pdf';
    $path = FileUploadPathService::getFileUploadPath($form->id, $name);
    Storage::put($path, 'old PDF');
    $matched = $form->submissions()->create(['data' => [$email => 'match@example.com'], 'status' => 'completed', 'public_id' => (string) Str::uuid()]);
    $draft = $form->submissions()->create([
        'data' => [$email => 'temporary@example.com', $file => [$name]], 'status' => 'partial', 'public_id' => (string) Str::uuid(),
    ]);
    $job = new StoreFormSubmissionJob($form, ['submission_id' => $draft->id, $email => 'second@example.com', $file => [$name]]);
    $job->markDraftCompletion();
    $draft->update(['data' => [$email => 'temporary@example.com', $file => []]]);
    $draft->storedFiles()->delete();
    expect($draft->versions()->count())->toBeGreaterThan(0);

    $this->actingAsGuest();
    $this->postJson(route('forms.answer', $form->slug), ['submission_hash' => $draft->public_id, $email => 'match@example.com'])->assertSuccessful();
    \App\Models\Forms\FormSubmissionFileDeletion::all()->each(
        fn ($entry): null => (new \App\Jobs\Form\DeletePendingSubmissionFile($entry->id))->handle()
    );
    expect(Storage::get($path))->toBe('old PDF');
    $job->handle();
    $copy = $form->submissions()->whereKeyNot($matched->id)->sole()->data[$file][0];
    expect($copy)->not->toBe($name)
        ->and(Storage::get(FileUploadPathService::getFileUploadPath($form->id, $copy)))->toBe('old PDF');
});

it('preserves the extension of a signed legacy file when isolating a new answer', function (): void {
    $name = 'legacy.pdf';
    $path = FileUploadPathService::getFileUploadPath($this->form->id, $name);
    Storage::put($path, 'original');
    $this->form->submissions()->create(['data' => ['attachment' => [$name]]]);
    $url = URL::publicSignedRoute('open.forms.submissions.file', [$this->form->id, FilenameUrlEncoder::encode($name)]);
    $job = new StoreFormSubmissionJob($this->form, ['attachment' => [$url]]);
    $job->handle();
    $copy = $this->form->submissions()->findOrFail($job->getSubmissionId())->data['attachment'][0];
    expect($copy)->toStartWith('legacy_')->toEndWith('.pdf')
        ->and(Storage::get(FileUploadPathService::getFileUploadPath($this->form->id, $copy)))->toBe('original');
});

it('matches a draft after a previous URL field becomes an upload', function (string $old, string $next): void {
    $user = $this->actingAsBusinessUser();
    $file = '550e8400-e29b-41d4-a716-446655440002';
    $email = '550e8400-e29b-41d4-a716-446655440003';
    $fields = [
        ['id' => $email, 'name' => 'Email', 'type' => 'email'],
        ['id' => $file, 'name' => 'Website', 'type' => 'url'],
    ];
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'database_fields_update' => [$email],
        'properties' => $fields,
    ]);
    $matched = $form->submissions()->create(['data' => [$email => 'match@example.com'], 'status' => 'completed', 'public_id' => (string) Str::uuid()]);
    $draft = $form->submissions()->create([
        'data' => [$email => 'temporary@example.com', $file => $old],
        'status' => 'partial', 'public_id' => (string) Str::uuid(),
    ]);
    $draft->update(['data' => [$email => 'temporary@example.com']]);
    expect($draft->versions()->count())->toBeGreaterThan(0);
    $fields[1]['file_upload'] = true;
    $form->update(['properties' => $fields]);
    if ($next !== 'active') {
        $upload = array_pop($fields);
        if ($next !== 'removed') {
            $fields[] = ['id' => $file, 'name' => 'Replacement', 'type' => $next];
        }
        $form->update(['properties' => $fields, 'removed_properties' => [$upload]]);
    }
    $this->actingAsGuest();
    $this->postJson(route('forms.answer', $form->slug), ['submission_hash' => $draft->public_id, $email => 'match@example.com'])->assertSuccessful();
    expect($form->submissions()->sole()->id)->toBe($matched->id)
        ->and($matched->storedFiles()->count())->toBe(0);
})->with(['https://example.test/old.pdf', 'example.test', '50%DE REMISE'])->with(['active', 'removed', 'text', 'number']);

it('retains a single registered upload on field ID zero through repeated saves and finalization', function (): void {
    $user = $this->actingAsBusinessUser();
    $text = '550e8400-e29b-41d4-a716-446655440003';
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'properties' => [
            ['id' => $text, 'type' => 'text', 'name' => 'Title'],
            ['id' => '0', 'type' => 'files', 'name' => 'Attachment'],
        ],
    ]);
    $this->actingAsGuest();
    $endpoint = route('forms.answer', $form->slug);
    $uuid = '550e8400-e29b-41d4-a716-446655440001';
    $file = 'report_' . $uuid . '.pdf';
    $path = FileUploadPathService::getFileUploadPath($form->id, $file);
    Storage::put(FileUploadPathService::getTmpFileUploadPath($uuid), 'uploaded PDF');
    $answers = [$text => 'Title', '0' => [$file]];
    $hash = $this->postJson($endpoint, $answers + ['is_partial' => true])->assertSuccessful()->json('submission_hash');
    $this->postJson($endpoint, $answers + ['is_partial' => true, 'submission_hash' => $hash])->assertSuccessful();
    expect($form->submissions()->sole()->data[0])->toBe([$file]);
    $this->postJson($endpoint, $answers + ['submission_hash' => $hash])->assertSuccessful();
    $row = $form->submissions()->sole();
    expect($row->data[0])->toBe([$file])
        ->and($row->storedFiles()->sole()->path)->toBe($path)
        ->and(Storage::allFiles(dirname($path)))->toBe([$path]);
    app(\App\Service\Forms\DeleteFormSubmission::class)->execute($form, $row->id);
    \App\Models\Forms\FormSubmissionFileDeletion::all()->each(
        fn ($entry): null => (new \App\Jobs\Form\DeletePendingSubmissionFile($entry->id))->handle()
    );
    Storage::assertMissing($path);
});
