<?php

use App\Http\Resources\FormResource;
use App\Mcp\Servers\OpnFormServer;
use App\Mcp\Tools\ListSubmissionsTool;
use App\Models\Forms\Form;
use App\Models\Forms\FormSubmission;
use App\Service\Storage\FilenameUrlEncoder;
use Illuminate\Support\Facades\DB;

it('paginates matching response values within the requested form and status', function (string $channel, string $search): void {
    $user = $this->actingAsUser();
    $workspace = createUserWorkspace($user);
    $form = createForm($user, $workspace, ['enable_partial_submissions' => true]);
    $field = $form->properties[0]['id'];

    $this->travel(-1)->minutes();
    $oldest = $form->submissions()->create(['data' => [$field => 'Match', $form->properties[2]['id'] => 10]]);
    $this->travelBack();

    $form->submissions()->create(['data' => [$field => 'Another Match', $form->properties[2]['id'] => 0]]);
    $form->submissions()->create(['data' => ['Match0' => 'unrelated', 'checked' => false]]);
    $form->submissions()->create([
        'data' => [$field => 'Partial Match 0'],
        'status' => FormSubmission::STATUS_PARTIAL,
    ]);
    createForm($user, $workspace)->submissions()->create(['data' => [$field => 'Outside Match 0']]);

    foreach (['[]', '["Match 0"]', '"Match 0"', '0', 'false', 'null'] as $json) {
        DB::table('form_submissions')->insert(['form_id' => $form->id, 'data' => $json]);
    }

    $params = ['search' => $search, 'status' => 'completed', 'page' => 2, 'per_page' => 1];

    if ($channel === 'http') {
        $this->getJson(route('open.forms.submissions.index', ['form' => $form, ...$params]))
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $oldest->id);
    } else {
        OpnFormServer::actingAs($user, 'oauth')->tool(ListSubmissionsTool::class, ['form_id' => $form->id, ...$params])
            ->assertOk()
            ->assertStructuredContentPath('pagination.total', 2)
            ->assertStructuredContentPath('pagination.page', 2)
            ->assertStructuredContentCount(1, 'submissions')
            ->assertStructuredContentPath('submissions.0.id', $oldest->id);
    }

    expect($form->submissions()->count())->toBe(10);
})->with(['http', 'mcp'])->with(['Match', '0']);

it('searches public answers stored as lists for consecutive numeric field IDs', function (string $search): void {
    $user = $this->actingAsUser();
    $draft = $this->makeForm($user, createUserWorkspace($user), ['properties' => [
        ['id' => '0', 'name' => 'Comment', 'type' => 'text'],
        ['id' => '1', 'name' => 'Count', 'type' => 'number'],
    ]]);
    $created = $this->postJson(route('open.forms.store'), (new FormResource($draft))->toArray(request()))
        ->assertSuccessful();
    $form = Form::findOrFail($created->json('form.id'));

    $this->postJson(route('forms.answer', $form), ['0' => 'Needle', '1' => 10, 'completion_time' => 5])
        ->assertOk();
    $answer = $form->submissions()->sole();
    expect(json_decode($answer->getRawOriginal('data')))->toBe(['Needle', 10]);

    $form->submissions()->create(['data' => ['unrelated']]);
    $form->submissions()->create(['data' => ['Needle', 10, 'unknown index']]);
    DB::table('form_submissions')->insert(['form_id' => $form->id, 'data' => json_encode('Needle 0')]);

    $this->getJson(route('open.forms.submissions.index', ['form' => $form, 'search' => $search]))
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $answer->id)
        ->assertJsonPath('data.0.data.0', 'Needle')
        ->assertJsonPath('data.0.data.1', 10);

    OpnFormServer::actingAs($user, 'oauth')->tool(ListSubmissionsTool::class, ['form_id' => $form->id, 'search' => $search])
        ->assertOk()
        ->assertStructuredContentPath('pagination.total', 1)
        ->assertStructuredContentPath('submissions.0.id', $answer->id)
        ->assertStructuredContentPath('submissions.0.responses.Comment (0)', 'Needle')
        ->assertStructuredContentPath('submissions.0.responses.Count (1)', 10);

    expect($answer->fresh()->getRawOriginal('data'))->toBe($answer->getRawOriginal('data'));
})->with(['Needle', '0']);

it('preserves the original field ID when searching a sparse numeric answer', function (): void {
    $user = $this->actingAsUser();
    $form = $this->createForm($user, createUserWorkspace($user), ['properties' => [
        ['id' => '0', 'name' => 'Comment', 'type' => 'text'],
        ['id' => '1', 'name' => 'Count', 'type' => 'number'],
    ]]);
    $form->submissions()->create(['data' => ['1' => 25]]);

    $this->getJson(route('open.forms.submissions.index', ['form' => $form, 'search' => '25']))
        ->assertOk()
        ->assertJsonMissingPath('data.0.data.0')
        ->assertJsonPath('data.0.data.1', 25);
});

it('formats files and rich text from field zero in HTTP search results', function (string $type): void {
    $user = $this->actingAsUser();
    $form = $this->createForm($user, createUserWorkspace($user), ['properties' => [
        ['id' => '0', 'name' => 'Details', 'type' => $type],
    ]]);
    $value = match ($type) {
        'rich_text' => '<p>Needle</p><script>bad()</script>',
        'signature' => 'Needle.png',
        default => ['Needle.png'],
    };
    $record = $form->submissions()->create(['data' => [$value]]);
    if ($type !== 'rich_text') {
        expect($record->storedFiles()->sole()->path)->toEndWith('Needle.png');
    }

    $response = $this->getJson(route('open.forms.submissions.index', ['form' => $form, 'search' => 'Needle']))
        ->assertOk()->assertJsonPath('meta.total', 1);
    if ($type === 'rich_text') {
        expect($response->json('data.0.data.0'))->toContain('Needle')->not->toContain('<script>');
    } else {
        $response->assertJsonPath('data.0.data.0.0.file_name', 'Needle.png');
        expect($response->json('data.0.data.0.0.file_url'))->toContain('signature=');
    }
})->with(['files', 'signature', 'rich_text']);

it('only accepts list indexes covered by current or removed answer fields', function (): void {
    $user = $this->actingAsUser();
    $form = createForm($user, createUserWorkspace($user), [
        'properties' => [
            ['id' => '0', 'name' => 'First', 'type' => 'text'],
            ['id' => '2', 'name' => 'Layout', 'type' => 'nf-text'],
            ['id' => '3', 'name' => 'Last', 'type' => 'text'],
        ],
        'removed_properties' => [['id' => '1', 'name' => 'Previous', 'type' => 'text']],
    ]);
    $first = $form->submissions()->create(['data' => ['Needle']]);
    $previous = $form->submissions()->create(['data' => ['other', 'Needle']]);
    $form->submissions()->create(['data' => ['other', 'other', 'Needle']]);

    expect($form->submissions()->searchValues($form, 'Needle')->orderBy('id')->pluck('id')->all())
        ->toBe([$first->id, $previous->id]);
});

it('preserves old attachments and new scalar values when a field ID is reused', function (string $id, string $type, string|int $value): void {
    $user = $this->actingAsUser();
    $kept = ['id' => '1', 'name' => 'Count', 'type' => 'number'];
    $form = $this->createForm($user, createUserWorkspace($user), ['properties' => [
        ['id' => $id, 'name' => 'Upload', 'type' => 'files'], $kept,
    ]]);
    $form->submissions()->create(['data' => [$id => ['document.pdf']]]);
    $updates = app(\App\Service\Forms\FormUpdateService::class);
    $updates->update($form, ['properties' => [$kept]]);
    $updates->update($form, ['properties' => [
        ['id' => $id, 'name' => 'Current', 'type' => $type], $kept,
    ]]);
    expect($form->removed_properties[0]['type'])->toBe('files');
    $form->submissions()->create(['data' => [$id => $value]]);

    $this->getJson(route('open.forms.submissions.index', ['form' => $form, 'search' => $value]))
        ->assertOk()->assertJsonPath("data.0.data.$id", $value);
    $old = $this->getJson(route('open.forms.submissions.index', ['form' => $form, 'search' => 'document']))
        ->assertOk()->assertJsonPath("data.0.data.$id.0.file_name", 'document.pdf');
    expect($old->json("data.0.data.$id.0.file_url"))->toContain('signature=');
})->with(['0', 'upload'])->with([['text', 'Needle'], ['number', 25]]);

it('keeps historical signed URLs when the replacement cannot own the value', function (string $oldType, string $type): void {
    $user = $this->actingAsUser();
    $file = $oldType === 'signature' ? 'sign_f18d161e-44a9-4bf8-a334-6ecf847436cf.png' : 'document.pdf';
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [['id' => 'previous', 'name' => 'Current', 'type' => $type]],
        'removed_properties' => [['id' => 'previous', 'name' => 'Previous', 'type' => $oldType]],
    ]);
    $form->submissions()->create(['data' => ['previous' => $oldType === 'signature' ? $file : [$file]]]);
    if ($type === 'number') {
        $form->submissions()->create(['data' => ['previous' => 77]]);
        $this->getJson(route('open.forms.submissions.index', ['form' => $form, 'search' => '77']))
            ->assertOk()->assertJsonPath('data.0.data.previous', 77);
    }
    $old = $this->getJson(route('open.forms.submissions.index', ['form' => $form, 'search' => $file]))
        ->assertOk()->assertJsonPath('data.0.data.previous.0.file_name', $file);
    expect($old->json('data.0.data.previous.0.file_url'))->toContain('signature=');
})->with([['signature', 'number'], ['signature', 'matrix'], ['files', 'nf-text']]);

it('separates historical uploads from structured answers with the same ID', function (string $oldType, array $newField, array $answer): void {
    $user = $this->actingAsUser();
    $file = 'paraphe_f18d161e-44a9-4bf8-a334-6ecf847436cf.pdf';
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [['id' => 'previous', 'name' => 'Current'] + $newField],
        'removed_properties' => [['id' => 'previous', 'name' => 'Previous', 'type' => $oldType]],
    ]);
    $form->submissions()->create(['data' => ['previous' => $oldType === 'signature' ? $file : [$file]]]);
    $form->submissions()->create(['data' => ['previous' => $answer]]);
    $this->getJson(route('open.forms.submissions.index', ['form' => $form, 'search' => '2025']))
        ->assertOk()->assertJsonPath('data.0.data.previous', $answer);
    $this->getJson(route('open.forms.submissions.index', ['form' => $form, 'search' => 'paraphe']))
        ->assertOk()->assertJsonPath('data.0.data.previous.0.file_name', $file);
})->with(['files', 'signature'])->with([
    [['type' => 'matrix', 'rows' => ['Year'], 'columns' => ['2025']], ['Year' => '2025']],
    [['type' => 'date', 'date_range' => true], ['2025-01-01', '2025-01-03']],
]);

it('distinguishes stored uploads from payment identifiers and URLs', function (string $oldType, string $type, string $answer): void {
    \Illuminate\Support\Facades\Storage::fake('local');
    $user = $this->actingAsUser();
    $file = 'doc_f18d161e-44a9-4bf8-a334-6ecf847436cf.pdf';
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [['id' => '0', 'name' => 'Current', 'type' => $type]],
        'removed_properties' => [['id' => '0', 'name' => 'Previous', 'type' => $oldType]],
    ]);
    \Illuminate\Support\Facades\Storage::put(\App\Service\Storage\FileUploadPathService::getFileUploadPath($form->id, $file), 'original');
    $form->submissions()->create(['data' => [$oldType === 'signature' ? $file : [$file]]]);
    $form->submissions()->create(['data' => [$answer]]);
    $results = $this->getJson(route('open.forms.submissions.index', ['form' => $form]))->assertOk()->json('data');
    $values = collect($results)->pluck('data.0');
    expect($values)->toContain($answer);
    expect($values->first(fn ($item): bool => is_array($item))[0]['file_name'])->toBe($file);
})->with(['files', 'signature'])->with([
    ['payment', 'pi_123'],
    ['url', 'example.com'],
    ['url', 'https://example.com/doc_f18d161e-44a9-4bf8-a334-6ecf847436cf.pdf'],
]);

it('retains all historical uploads when only some matrix keys overlap or URLs store files', function (array $replacement, string $previous): void {
    $user = $this->actingAsUser();
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [['id' => 'upload', 'name' => 'Current'] + $replacement],
        'removed_properties' => [['id' => 'upload', 'name' => 'Previous', 'type' => $previous]],
    ]);
    $form->submissions()->create(['data' => ['upload' => ['first.pdf', 'second.pdf']]]);
    $this->getJson(route('open.forms.submissions.index', ['form' => $form, 'search' => 'first']))
        ->assertOk()->assertJsonPath('data.0.data.upload.0.file_name', 'first.pdf')
        ->assertJsonPath('data.0.data.upload.1.file_name', 'second.pdf');
    if ($replacement['type'] === 'matrix') {
        $form->submissions()->create(['data' => ['upload' => ['Yes']]]);
        $this->getJson(route('open.forms.submissions.index', ['form' => $form, 'search' => 'Yes']))
            ->assertOk()->assertJsonPath('data.0.data.upload', ['Yes']);
    }
})->with([
    [['type' => 'url', 'file_upload' => true], 'signature'],
    [['type' => 'url', 'file_upload' => true], 'files'],
    [['type' => 'matrix', 'rows' => ['0', 'Year'], 'columns' => ['Yes', 'No']], 'files'],
    [['type' => 'matrix', 'rows' => ['0', '1'], 'columns' => ['Yes', 'No']], 'files'],
]);

it('does not turn answers from an earlier field into fictitious uploads', function (string $type, string $previous, mixed $value): void {
    $user = $this->actingAsUser();
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [
            ['id' => '0', 'name' => 'Upload', 'type' => $type],
            ['id' => '1', 'name' => 'Count', 'type' => 'number'],
        ],
        'removed_properties' => [['id' => '0', 'name' => 'Previous', 'type' => $previous]],
    ]);
    $form->submissions()->create(['data' => [$value, 10]]);
    $this->getJson(route('open.forms.submissions.index', ['form' => $form, 'search' => '10']))
        ->assertOk()->assertJsonPath('data.0.data.0', $value);
    $file = 'signed_f18d161e-44a9-4bf8-a334-6ecf847436cf.pdf';
    $form->submissions()->create(['data' => [$type === 'files' ? [$file] : $file, 42]]);
    $this->getJson(route('open.forms.submissions.index', ['form' => $form, 'search' => 'signed']))
        ->assertOk()->assertJsonPath('data.0.data.0.0.file_name', $file);
})->with(['files', 'signature'])->with([
    ['number', 25],
    ['number', '25'],
    ['checkbox', true],
    ['text', 'Previous answer'],
    ['date', ['2025-01-01', '2025-02-01']],
    ['matrix', ['Year' => '2025']],
]);

it('keeps scalar partial uploads signed after an ID is reused by a number', function (): void {
    \Illuminate\Support\Facades\Storage::fake('local');
    $user = $this->actingAsBusinessUser();
    $id = '550e8400-e29b-41d4-a716-446655440002';
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [['id' => $id, 'name' => 'Upload', 'type' => 'files']],
        'enable_partial_submissions' => true,
    ]);
    $uuid = '550e8400-e29b-41d4-a716-446655440001';
    $file = 'document_' . $uuid . '.pdf';
    \Illuminate\Support\Facades\Storage::put(\App\Service\Storage\FileUploadPathService::getTmpFileUploadPath($uuid), 'test');
    $this->postJson(route('forms.answer', $form->slug), [$id => $file, 'is_partial' => true])->assertSuccessful();
    expect($form->submissions()->sole()->data[$id])->toBe($file);
    $updates = app(\App\Service\Forms\FormUpdateService::class);
    $updates->update($form, ['properties' => []]);
    $updates->update($form, ['properties' => [['id' => $id, 'name' => 'Count', 'type' => 'number']]]);
    $this->getJson(route('open.forms.submissions.index', ['form' => $form, 'status' => 'partial', 'search' => 'document']))
        ->assertOk()->assertJsonPath("data.0.data.$id.0.file_name", $file);
});

it('signs historical uploads when a numeric field replaces them', function (string $oldType, string $file, bool $encoded): void {
    $user = $this->actingAsUser();
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [['id' => 'previous', 'name' => 'Count', 'type' => 'number']],
        'removed_properties' => [['id' => 'previous', 'name' => 'Previous', 'type' => $oldType]],
    ]);
    $form->submissions()->create(['data' => ['previous' => $encoded ? FilenameUrlEncoder::encode($file) : $file]]);
    $result = $this->getJson(route('open.forms.submissions.index', ['form' => $form]))
        ->assertOk()->assertJsonPath('data.0.data.previous.0.file_name', $file);
    expect($result->json('data.0.data.previous.0.file_url'))->toContain('signature=');
})->with(['files', 'signature'])->with(['Needle.png', 'document_f18d161e-44a9-4bf8-a334-6ecf847436cf.pdf'])->with([true, false]);

it('downloads and removes historical signatures with unusual names only when the exact file exists', function (string $file): void {
    \Illuminate\Support\Facades\Storage::fake('local');
    \Illuminate\Support\Facades\Queue::fake();
    $user = $this->actingAsUser();
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [['id' => 'previous', 'name' => 'Count', 'type' => 'number']],
        'removed_properties' => [['id' => 'previous', 'name' => 'Previous', 'type' => 'signature']],
    ]);
    $path = \App\Service\Storage\FileUploadPathService::getFileUploadPath($form->id, $file);
    $answer = ['previous' => $file];
    $paths = app(\App\Service\Forms\SubmissionFilePathService::class);
    expect($paths->fromData($form, $answer))->toBe([]);
    $submission = $form->submissions()->create(['data' => $answer]);
    \Illuminate\Support\Facades\Storage::put($path, 'legacy');
    $url = $this->getJson(route('open.forms.submissions.index', ['form' => $form]))
        ->assertOk()->assertJsonPath('data.0.data.previous.0.file_name', $file)->json('data.0.data.previous.0.file_url');
    $download = $this->get($url)->assertOk()->assertDownload();
    expect($download->getFile()->getFilename())->toBe($file);
    if (str_contains($file, '%')) {
        expect($download->headers->get('Content-Disposition'))->toContain('filename*=utf-8' . "''" . rawurlencode($file));
    }
    expect($paths->fromData($form, $answer))->toBe([$path]);
    app(\App\Service\Forms\DeleteFormSubmission::class)->execute($form, $submission->id);
    $deletion = \App\Models\Forms\FormSubmissionFileDeletion::where('path', $path)->sole();
    (new \App\Jobs\Form\DeletePendingSubmissionFile($deletion->id))->handle();
    \Illuminate\Support\Facades\Storage::assertMissing($path);
})->with(['scan%2Ffinal.png', 'scan%23final.png', 'scan 14:30.png', 'scan 14:30_550e8400-e29b-41d4-a716-446655440000.png']);

it('respects the current field constraints when recovering older uploads', function (array $field, mixed $old, mixed $current): void {
    \Illuminate\Support\Facades\Storage::fake('local');
    $user = $this->actingAsUser();
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [['id' => 'key', 'name' => 'New'] + $field],
        'removed_properties' => [['id' => 'key', 'name' => 'Previous', 'type' => is_array($old) ? 'files' : 'signature']],
    ]);
    $paths = app(\App\Service\Forms\SubmissionFilePathService::class);
    if (is_numeric($old)) {
        expect($paths->fromData($form, ['key' => $old]))->toBe([]);
    }
    $stored = [];
    foreach ((array) $old as $name) {
        $path = \App\Service\Storage\FileUploadPathService::getFileUploadPath($form->id, $name);
        \Illuminate\Support\Facades\Storage::put($path, 'legacy');
        $stored[] = $path;
    }
    if (is_numeric($current)) {
        // A valid active answer wins even if a different row has a file with that name.
        \Illuminate\Support\Facades\Storage::put(\App\Service\Storage\FileUploadPathService::getFileUploadPath($form->id, $current), 'other');
    }
    $previous = $form->submissions()->create(['status' => 'completed', 'data' => ['key' => $old]]);
    $form->submissions()->create(['data' => ['key' => $current]]);
    $rows = $this->getJson(route('open.forms.submissions.index', ['form' => $form]))->assertOk()->json('data');
    $values = collect($rows)->pluck('data.key');
    expect($values)->toContain($current);
    $files = $values->first(fn ($value): bool => isset($value[0]['file_url']));
    expect(array_column($files ?? [], 'file_name'))->toBe((array) $old)
        ->and($paths->fromData($form, ['key' => $old], partial: false))->toBe($stored)
        ->and($previous->storedFiles()->pluck('path')->all())->toEqualCanonicalizing($stored)
        ->and($paths->fromData($form, ['key' => $current], partial: false))->toBe([]);
    $this->get($files[0]['file_url'])->assertOk()->assertDownload(((array) $old)[0]);
})->with([
    'mask' => [['type' => 'text', 'input_mask' => '99999'], 'sign_550e8400-e29b-41d4-a716-446655440000.png', '12345'],
    'upper limit' => [['type' => 'multi_select', 'allow_creation' => true, 'max_selection' => 1], ['one.pdf', 'two.pdf'], ['one.pdf']],
    'lower limit' => [['type' => 'multi_select', 'allow_creation' => true, 'min_selection' => 2], ['one.pdf'], ['one.pdf', 'two.pdf']],
    'generated UUID' => [['type' => 'text', 'generates_uuid' => true], 'sign_550e8400-e29b-41d4-a716-446655440000.png', '550e8400-e29b-41d4-a716-446655440000'],
    'generated counter' => [['type' => 'text', 'generates_auto_increment_id' => true], 'sign_550e8400-e29b-41d4-a716-446655440000.png', '12345'],
    'reverse dates' => [['type' => 'date', 'date_range' => true], ['2025-03-02', '2025-03-01'], ['2025-03-01', '2025-03-02']],
    'invalid date' => [['type' => 'date'], '2025-02-30', '2025-02-28'],
    'invalid range element' => [['type' => 'date', 'date_range' => true], ['2025-01-01', '2025-02-30'], ['2025-01-01', '2025-02-28']],
    'numeric filename' => [['type' => 'email'], '001.001', 'name@example.com'],
    'valid numeric answer' => [['type' => 'number'], 'one.pdf', '001.001'],
]);

it('distinguishes an old upload from an incomplete matrix using submission status', function (bool $required, bool $partial, bool $hidden): void {
    \Illuminate\Support\Facades\Storage::fake('local');
    \Illuminate\Support\Facades\Queue::fake();
    $user = $this->actingAsUser();
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [[
            'id' => 'reused', 'type' => 'matrix', 'name' => 'New', 'required' => $required, 'hidden' => $hidden,
            'rows' => ['0', '1'], 'columns' => ['notice.pdf'],
        ]],
        'removed_properties' => [['id' => 'reused', 'type' => 'files', 'name' => 'Old']],
    ]);
    $path = \App\Service\Storage\FileUploadPathService::getFileUploadPath($form->id, 'notice.pdf');
    \Illuminate\Support\Facades\Storage::put($path, 'legacy');
    $submission = $form->submissions()->create([
        'status' => $partial ? 'partial' : 'completed',
        'data' => ['reused' => ['notice.pdf']],
    ]);
    $response = $this->getJson(route('open.forms.submissions.index', ['form' => $form, 'status' => 'all']))->assertOk();
    $historical = $required && !$partial && !$hidden;
    if ($historical) {
        $url = $response->assertJsonPath('data.0.data.reused.0.file_name', 'notice.pdf')->json('data.0.data.reused.0.file_url');
        $this->get($url)->assertOk()->assertDownload('notice.pdf');
    } else {
        $response->assertJsonPath('data.0.data.reused', ['notice.pdf']);
    }
    expect($submission->storedFiles()->where('path', $path)->exists())->toBe($historical);
    // Simulate a submission predating the registry. Only the original snapshot
    // can retain this path once the version containing the upload rotates out.
    $submission->storedFiles()->delete();
    foreach (range(1, 6) as $revision) {
        $submission->update(['status' => 'completed', 'data' => ['reused' => ['Yes', 'No'], 'revision' => $revision]]);
    }
    expect($submission->storedFiles()->where('path', $path)->exists())->toBe($historical);
    app(\App\Service\Forms\DeleteFormSubmission::class)->execute($form, $submission->id);
    expect(\App\Models\Forms\FormSubmissionFileDeletion::where('path', $path)->exists())->toBe($historical);
})->with([[true, false, false], [true, true, false], [false, false, false], [true, false, true]]);

it('distinguishes scalar signatures from multi-select answers allowing new choices', function (bool $allowCreation): void {
    $user = $this->actingAsUser();
    $file = 'sign_550e8400-e29b-41d4-a716-446655440000.png';
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [['id' => 'previous', 'name' => 'Current', 'type' => 'multi_select', 'allow_creation' => $allowCreation]],
        'removed_properties' => [['id' => 'previous', 'name' => 'Previous', 'type' => 'signature']],
    ]);
    $form->submissions()->create(['data' => ['previous' => $file]]);
    $form->submissions()->create(['data' => ['previous' => ['Choice.pdf']]]);
    $rows = $this->getJson(route('open.forms.submissions.index', ['form' => $form]))->assertOk()->json('data');
    $values = collect($rows)->pluck('data.previous');
    expect($values)->toContain(['Choice.pdf']);
    $signature = $values->first(fn ($value): bool => isset($value[0]['file_url']));
    expect($signature[0]['file_name'] ?? null)->toBe($file);
    expect($signature[0]['file_url'])->toContain('signature=');
})->with([false, true]);

it('does not present earlier choices as signature files', function (string $key, bool $reuseAgain): void {
    $user = $this->actingAsUser();
    $file = 'sign_550e8400-e29b-41d4-a716-446655440000.png';
    $signature = ['id' => $key, 'name' => 'Signature', 'type' => 'signature'];
    $removed = [['id' => $key, 'name' => 'Previous', 'type' => 'multi_select']];
    if ($reuseAgain) {
        $removed[] = $signature;
    }
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [
            $reuseAgain ? ['id' => $key, 'name' => 'Count', 'type' => 'number'] : $signature,
            ['id' => 'note', 'name' => 'Note', 'type' => 'text'],
        ],
        'removed_properties' => $removed,
    ]);
    $form->submissions()->create(['data' => [$key => ['Choice.pdf'], 'note' => 'choices']]);
    $form->submissions()->create(['data' => [$key => $file, 'note' => 'signed']]);
    $rows = $this->getJson(route('open.forms.submissions.index', ['form' => $form]))->assertOk()->json('data');
    $values = collect($rows)->pluck("data.$key", 'data.note');
    expect($values['choices'])->toBe(['Choice.pdf'])
        ->and($values['signed'][0]['file_name'])->toBe($file)
        ->and($values['signed'][0]['file_url'])->toContain('signature=');
})->with(['0', 'previous'])->with([false, true]);

it('round trips a scalar upload from a URL field through public editing', function (): void {
    \Illuminate\Support\Facades\Storage::fake('local');
    $user = $this->actingAsBusinessUser();
    $id = '550e8400-e29b-41d4-a716-446655440002';
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [
            ['id' => $id, 'name' => 'Upload', 'type' => 'url', 'file_upload' => true],
            ['id' => 'note', 'name' => 'Note', 'type' => 'text'],
        ],
        'enable_partial_submissions' => true,
        'editable_submissions' => true,
    ]);
    $this->actingAsGuest();
    $uuid = '550e8400-e29b-41d4-a716-446655440001';
    $file = 'document_' . $uuid . '.pdf';
    \Illuminate\Support\Facades\Storage::put(\App\Service\Storage\FileUploadPathService::getTmpFileUploadPath($uuid), 'test');
    $url = route('forms.answer', $form->slug);
    $hash = $this->postJson($url, [$id => $file, 'is_partial' => true])->assertSuccessful()->json('submission_hash');
    expect($form->submissions()->sole()->data[$id])->toBe($file);
    $response = $this->getJson(route('forms.fetchSubmission', ['form' => $form->slug, 'submission_id' => $hash]))
        ->assertOk()->assertJsonPath("data.$id.0.file_name", $file);
    $this->postJson($url, [
        'submission_id' => $hash, 'note' => 'Updated', $id => [$response->json("data.$id.0.file_url")],
    ])->assertSuccessful();
    expect($form->submissions()->sole()->data)->toMatchArray([$id => [$file], 'note' => 'Updated']);
});

it('distinguishes stored uploads from permitted choices in a closed list', function (string $type, string $previous, bool $open): void {
    $user = $this->actingAsUser();
    $file = 'document_f18d161e-44a9-4bf8-a334-6ecf847436cf.pdf';
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [[
            'id' => 'reused', 'type' => $type, 'name' => 'New', 'allow_creation' => $open,
            $type => ['options' => [['name' => 'Choice.pdf'], ['name' => 'Yes']]],
        ]],
        'removed_properties' => [['id' => 'reused', 'type' => $previous, 'name' => 'Old']],
    ]);
    $answer = $type === 'select' ? 'Choice.pdf' : ['Choice.pdf'];
    $stored = $previous === 'signature' ? $file : [$file];
    $form->submissions()->create(['data' => ['reused' => $stored]]);
    $form->submissions()->create(['data' => ['reused' => $answer]]);
    $this->getJson(route('open.forms.submissions.index', ['form' => $form, 'search' => 'Choice']))
        ->assertOk()->assertJsonPath('data.0.data.reused', $answer);
    $response = $this->getJson(route('open.forms.submissions.index', ['form' => $form, 'search' => 'document']))->assertOk();
    if ($open) {
        $response->assertJsonPath('data.0.data.reused', $stored);
    } else {
        $response->assertJsonPath('data.0.data.reused.0.file_name', $file);
    }
})->with([['select', 'signature'], ['multi_select', 'files']])->with([true, false]);

it('never registers choices as historical signatures when deleting a response', function (): void {
    \Illuminate\Support\Facades\Storage::fake('local');
    $user = $this->actingAsUser();
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [['id' => '0', 'type' => 'multi_select', 'name' => 'Choice', 'allow_creation' => true]],
        'removed_properties' => [['id' => '0', 'type' => 'signature', 'name' => 'Previous']],
    ]);
    $path = \App\Service\Storage\FileUploadPathService::getFileUploadPath($form->id, 'Choice.pdf');
    \Illuminate\Support\Facades\Storage::put($path, 'signature');
    $owner = $form->submissions()->create(['data' => ['Choice.pdf']]);
    $choice = $form->submissions()->create(['data' => [['Choice.pdf']]]);
    expect($owner->storedFiles()->sole()->path)->toBe($path)
        ->and($choice->storedFiles()->count())->toBe(0);
    app(\App\Service\Forms\DeleteFormSubmission::class)->execute($form, $choice->id);
    expect(\App\Models\Forms\FormSubmissionFileDeletion::where('path', $path)->exists())->toBeFalse();
    \Illuminate\Support\Facades\Storage::assertExists($path);
});

it('recognizes nonstandard historical names only when stored on the same form', function (string $file, string $type): void {
    \Illuminate\Support\Facades\Storage::fake('local');
    $user = $this->actingAsUser();
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [[
            'id' => 'reused', 'type' => $type, 'file_upload' => $type === 'url', 'name' => 'New', 'allow_creation' => false,
            'multi_select' => ['options' => [['name' => 'Yes'], ['name' => 'No']]],
        ]],
        'removed_properties' => [['id' => 'reused', 'type' => 'files', 'name' => 'Old']],
    ]);
    $path = \App\Service\Storage\FileUploadPathService::getFileUploadPath($form->id, $file);
    $answer = ['reused' => [$file]];
    $paths = app(\App\Service\Forms\SubmissionFilePathService::class);
    expect($paths->fromData($form, $answer))->toBe([]);
    \Illuminate\Support\Facades\Storage::put($path, 'legacy');
    expect($paths->fromData($form, $answer))->toBe([$path]);
    if ($type === 'url') {
        expect($paths->fromData($form, ['reused' => $file]))->toBe([$path]);
    }
    $answer['reused'][] = 'document.pdf';
    $form->submissions()->create(['data' => $answer]);
    $url = $this->getJson(route('open.forms.submissions.index', ['form' => $form, 'search' => $file]))
        ->assertOk()->assertJsonPath('data.0.data.reused.0.file_name', $file)
        ->assertJsonPath('data.0.data.reused.1.file_name', 'document.pdf')->json('data.0.data.reused.0.file_url');
    $this->get($url)->assertOk()->assertDownload($file);
})->with(['logo@2x_550e8400-e29b-41d4-a716-446655440000.png', 'logo@2x.png', 'logo+print.png', 'logo[2].png', 'README'])->with(['multi_select', 'url']);

it('keeps multiline answers out of the upload registry after a field change', function (string $answer): void {
    \Illuminate\Support\Facades\Storage::fake('local');
    $user = $this->actingAsUser();
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [['id' => 'reused', 'type' => 'text', 'name' => 'Old']],
    ]);
    $form->submissions()->create(['data' => ['reused' => $answer]]);
    $form->update([
        'properties' => [['id' => 'reused', 'type' => 'files', 'name' => 'Upload']],
        'removed_properties' => $form->properties,
    ]);

    $this->getJson(route('open.forms.submissions.index', ['form' => $form]))
        ->assertOk()->assertJsonPath('data.0.data.reused', $answer);
    expect(app(\App\Service\Forms\SubmissionFilePathService::class)->fromData($form, ['reused' => $answer]))->toBe([]);
})->with(["First line\nSecond line", 'First%0D%0ASecond', "First\tSecond.pdf", \App\Service\Storage\FilenameUrlEncoder::encode("First\nSecond.pdf")]);

it('distinguishes existing signature names containing an at sign from valid email answers', function (): void {
    \Illuminate\Support\Facades\Storage::fake('local');
    $user = $this->actingAsUser();
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [['id' => 'reused', 'type' => 'email', 'name' => 'Email']],
        'removed_properties' => [['id' => 'reused', 'type' => 'signature', 'name' => 'Signature']],
    ]);
    $file = 'logo@2x_550e8400-e29b-41d4-a716-446655440000.png';
    $email = 'name@example.com';
    $path = \App\Service\Storage\FileUploadPathService::getFileUploadPath($form->id, $file);
    \Illuminate\Support\Facades\Storage::put($path, 'legacy');
    $form->submissions()->create(['data' => ['reused' => $file]]);
    $form->submissions()->create(['data' => ['reused' => $email]]);

    $this->getJson(route('open.forms.submissions.index', ['form' => $form, 'search' => 'example']))
        ->assertOk()->assertJsonPath('data.0.data.reused', $email);
    $url = $this->getJson(route('open.forms.submissions.index', ['form' => $form, 'search' => 'logo']))
        ->assertOk()->assertJsonPath('data.0.data.reused.0.file_name', $file)->json('data.0.data.reused.0.file_url');
    $this->get($url)->assertOk()->assertDownload($file);
});

it('preserves the literal storage key when its name also decodes as base64url', function (): void {
    \Illuminate\Support\Facades\Storage::fake('local');
    \Illuminate\Support\Facades\Queue::fake();
    $user = $this->actingAsUser();
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [['id' => 'file', 'name' => 'Attachment', 'type' => 'files']],
    ]);
    $file = 'c2Nhbi5wZGY';
    $path = \App\Service\Storage\FileUploadPathService::getFileUploadPath($form->id, $file);
    \Illuminate\Support\Facades\Storage::put($path, 'legacy');
    $submission = $form->submissions()->create(['data' => ['file' => [$file]]]);
    $submission->storedFiles()->delete();
    $url = $this->getJson(route('open.forms.submissions.index', ['form' => $form]))
        ->assertOk()->assertJsonPath('data.0.data.file.0.file_name', $file)->json('data.0.data.file.0.file_url');
    $this->get($url)->assertOk()->assertDownload($file);
    app(\App\Service\Forms\DeleteFormSubmission::class)->execute($form, $submission->id);
    $deletion = \App\Models\Forms\FormSubmissionFileDeletion::where('path', $path)->sole();
    (new \App\Jobs\Form\DeletePendingSubmissionFile($deletion->id))->handle();
    \Illuminate\Support\Facades\Storage::assertMissing($path);
});

it('keeps text serializable when an earlier upload field contains a percent sequence', function (): void {
    $user = $this->actingAsUser();
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [['id' => 'key', 'name' => 'Discount', 'type' => 'text']],
        'removed_properties' => [['id' => 'key', 'name' => 'Document', 'type' => 'files']],
    ]);
    $data = ['key' => '50%DE REMISE'];
    $output = (new \App\Service\Forms\FormSubmissionFormatter($form, $data))->showRemovedFields()->getCleanKeyValue();
    expect(json_encode($output, JSON_THROW_ON_ERROR))->toContain('50%DE REMISE');
});

it('keeps an incomplete selection in a draft when a multi-select replaces a URL upload', function (): void {
    $user = $this->actingAsUser();
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [[
            'id' => 'reused', 'type' => 'multi_select', 'name' => 'New', 'min_selection' => 2,
            'options' => [['name' => 'Version 1.0'], ['name' => 'Version 2.0']],
        ]],
        'removed_properties' => [['id' => 'reused', 'type' => 'url', 'file_upload' => true, 'name' => 'Old']],
    ]);
    $draft = $form->submissions()->create(['status' => 'partial', 'data' => ['reused' => ['Version 1.0']]]);
    $this->getJson(route('open.forms.submissions.index', ['form' => $form, 'status' => 'all']))
        ->assertOk()->assertJsonPath('data.0.data.reused', ['Version 1.0']);
    expect($draft->storedFiles()->count())->toBe(0);
});

it('protects another registered owner when deleting an ambiguous encoded answer', function (): void {
    \Illuminate\Support\Facades\Storage::fake('local');
    \Illuminate\Support\Facades\Queue::fake();
    $user = $this->actingAsUser();
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [['id' => 'doc', 'type' => 'text', 'name' => 'Old field']],
    ]);
    $old = $form->submissions()->create(['data' => ['doc' => 'c2Nhbi5wZGY']]);
    $form->update([
        'removed_properties' => $form->properties,
        'properties' => [['id' => 'doc', 'type' => 'files', 'name' => 'Document']],
    ]);
    $path = \App\Service\Storage\FileUploadPathService::getFileUploadPath($form->id, 'scan.pdf');
    \Illuminate\Support\Facades\Storage::put($path, 'original');
    $owner = $form->submissions()->create(['data' => ['doc' => ['scan.pdf']]]);
    expect($owner->storedFiles()->sole()->path)->toBe($path);
    foreach ([$old, $owner] as $answer) {
        app(\App\Service\Forms\DeleteFormSubmission::class)->execute($form, $answer->id);
        $deletion = \App\Models\Forms\FormSubmissionFileDeletion::where('path', $path)->sole();
        (new \App\Jobs\Form\DeletePendingSubmissionFile($deletion->id))->handle();
        expect(\Illuminate\Support\Facades\Storage::exists($path))->toBe($answer === $old);
    }
});

it('never signs a former upload URL without a backing file after another field replaces it', function (string $domain): void {
    Storage::fake('local');
    $user = $this->actingAsUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'properties' => [['id' => 'reused', 'type' => 'number', 'name' => 'Amount']],
        'removed_properties' => [['id' => 'reused', 'type' => 'url', 'file_upload' => true, 'name' => 'Old URL']],
    ]);
    $submission = $form->submissions()->create(['data' => ['reused' => $domain]]);
    $this->getJson(route('open.forms.submissions.index', ['form' => $form]))
        ->assertOk()->assertJsonPath('data.0.data.reused', $domain);
    expect($submission->storedFiles()->count())->toBe(0);
})->with(['example.test', 'portal_550e8400-e29b-41d4-a716-446655440000.example.org']);

it('preserves nullable matrix rows after an upload field is replaced', function (string $row, bool $draft): void {
    $user = $this->actingAsUser();
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [[
            'id' => 'reused', 'type' => 'matrix', 'name' => 'New', 'required' => $draft,
            'rows' => ['0', $row], 'columns' => ['Version 1.0'],
        ]],
        'removed_properties' => [['id' => 'reused', 'type' => 'url', 'file_upload' => true, 'name' => 'Old']],
    ]);
    $answer = [0 => 'Version 1.0', $row => null];
    $submission = $form->submissions()->create([
        'status' => $draft ? 'partial' : 'completed', 'data' => ['reused' => $answer],
    ]);
    $this->getJson(route('open.forms.submissions.index', ['form' => $form, 'status' => 'all']))
        ->assertOk()->assertJsonPath('data.0.data.reused', $answer);
    expect($submission->storedFiles()->count())->toBe(0);
})->with(['Year', '1'])->with([true, false]);

it('reads and removes historical uploads independently of live matrix rules', function (array $matrix): void {
    \Illuminate\Support\Facades\Queue::fake();
    $user = $this->actingAsUser();
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [
            ['id' => 'reused', 'type' => 'matrix', 'name' => 'New'] + $matrix,
            ['id' => 'date', 'type' => 'date', 'name' => 'Date'],
        ],
        'removed_properties' => [['id' => 'reused', 'type' => 'files', 'name' => 'Old']],
    ]);
    $submission = $form->submissions()->create(['data' => [
        'reused' => ['document.pdf'], 'date' => ['2025-01-01', '2025-01-03'],
    ]]);
    $this->getJson(route('open.forms.submissions.index', ['form' => $form]))
        ->assertOk()->assertJsonPath('data.0.data.reused.0.file_name', 'document.pdf');
    $submission->storedFiles()->delete();
    app(\App\Service\Forms\DeleteFormSubmission::class)->execute($form, $submission->id);
    $path = \App\Service\Storage\FileUploadPathService::getFileUploadPath($form->id, 'document.pdf');
    expect(\App\Models\Forms\FormSubmissionFileDeletion::where('path', $path)->exists())->toBeTrue();
})->with([
    [['rows' => ['0']]],
    [['columns' => ['Yes']]],
    [['rows' => ['0'], 'columns' => null]],
    [[
        'rows' => ['0'], 'columns' => ['Yes', 'No'],
        'logic' => [
            'actions' => ['require-answer'],
            'conditions' => ['value' => [
                'property_meta' => ['id' => 'date', 'type' => 'date'], 'operator' => 'past_week', 'value' => '{}',
            ]],
        ],
    ]],
]);

it('signs only actual uploads after a matrix becomes a file field in MCP and exports', function (string $channel, array $matrix): void {
    \Illuminate\Support\Facades\Storage::fake('local');
    $user = $this->actingAsUser();
    $form = $this->createForm($user, createUserWorkspace($user), [
        'properties' => [['id' => 'doc', 'name' => 'Document', 'type' => 'files']],
        'removed_properties' => [['id' => 'doc', 'name' => 'Choices', 'type' => 'matrix']],
    ]);
    $owner = $form->submissions()->create(['data' => ['doc' => ['A%20B.pdf']]]);
    \Illuminate\Support\Facades\Storage::put("forms/{$form->id}/submissions/A B.pdf", 'owner');

    $answer = $form->submissions()->create(['data' => ['doc' => $matrix]]);
    if ($channel === 'http') {
        $rows = $this->getJson(route('open.forms.submissions.index', ['form' => $form]))
            ->assertOk()->json('data');
        expect(collect($rows)->firstWhere('id', $answer->id)['data']['doc'])->toBe($matrix);
        expect($answer->storedFiles()->count())->toBe(0);
        return;
    }

    $read = fn ($row): array|string|\Illuminate\Support\Collection => $channel === 'mcp'
        ? app(\App\Service\Forms\McpSubmissionService::class)->get($user, $form->id, $row->id)['responses']['Document (doc)']
        : app(\App\Service\Forms\FormExportService::class)->formatSubmissionForExport($form, $row, ['doc' => true])['Document (doc)'];

    expect($read($answer))->toBe($channel === 'mcp' ? $matrix : implode(',', $matrix));
    $file = $read($owner);
    $this->get($channel === 'mcp' ? $file[0]['file_url'] : $file)->assertOk();
})->with(['mcp', 'csv', 'http'])->with([
    [['Line' => 'A%20B.pdf']],
    [[0 => 'A%20B.pdf', 'Year' => null]],
    [[2025 => 'A%20B.pdf']],
    [[0 => null, 2 => 'A%20B.pdf']],
]);
