<?php

use App\Events\Models\FormSubmissionSaved;
use App\Jobs\Form\DeletePendingSubmissionFile;
use App\Jobs\Form\StoreFormSubmissionJob;
use App\Models\Forms\FormSubmission;
use App\Models\Forms\FormSubmissionFileDeletion;
use App\Service\Forms\DeleteFormSubmission;
use App\Service\Storage\FileUploadPathService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');
    config()->set('app.url', 'http://localhost');
});

function createFileRollbackForm($test, ?string $prefill = null)
{
    $user = $test->createUser();

    return $test->createForm($user, $test->createUserWorkspace($user), [
        'enable_partial_submissions' => true,
        'properties' => [
            ['id' => 'attachment', 'name' => 'Attachment', 'type' => 'files', 'prefill' => $prefill],
            ['id' => 'signature', 'name' => 'Signature', 'type' => 'signature'],
        ],
    ]);
}

it('rolls back only newly written files and can replay the serialized draft completion', function (): void {
    $fileName = 'cover_550e8400-e29b-41d4-a716-446655440000.png';
    Storage::put('assets/forms/' . $fileName, 'shared cover');
    $url = route('forms.assets.show', $fileName);
    $form = createFileRollbackForm($this, $url);
    $directory = FileUploadPathService::getFileUploadPath($form->id);
    $existing = 'draft_550e8400-e29b-41d4-a716-446655440002.pdf';
    Storage::put("$directory/$existing", 'draft upload');
    Storage::put("$directory/$fileName", 'other upload');
    $form->submissions()->create([
        'status' => FormSubmission::STATUS_COMPLETED, 'data' => ['attachment' => [$fileName]],
    ]);
    $draft = $form->submissions()->create([
        'status' => FormSubmission::STATUS_PARTIAL, 'data' => ['attachment' => [$existing]],
    ]);
    $uuid = '550e8400-e29b-41d4-a716-446655440001';
    $tmp = FileUploadPathService::getTmpFileUploadPath($uuid);
    $upload = "receipt_$uuid.pdf";
    Storage::put($tmp, 'new upload');
    $job = new StoreFormSubmissionJob($form, [
        'submission_id' => $draft->id,
        'attachment' => [$existing, $upload, $fileName, $url],
        'signature' => 'data:image/png;base64,' . base64_encode('signature'),
    ]);
    $job->markDraftCompletion();
    $payload = serialize($job);

    DB::statement("CREATE TRIGGER fail_completion AFTER UPDATE ON form_submissions
        BEGIN SELECT RAISE(ABORT, 'failed completion'); END");
    expect(fn (): null => unserialize($payload)->handle())->toThrow(QueryException::class, 'failed completion');
    DB::statement('DROP TRIGGER fail_completion');

    expect($draft->refresh()->status)->toBe(FormSubmission::STATUS_PARTIAL)
        ->and($draft->data['attachment'])->toBe([$existing])
        ->and(Storage::allFiles($directory))->toEqualCanonicalizing(["$directory/$existing", "$directory/$fileName"])
        ->and(Storage::get($tmp))->toBe('new upload');

    unserialize($payload)->handle();
    expect($draft->refresh()->status)->toBe(FormSubmission::STATUS_COMPLETED);
    [$owned, $new, $copied, $prefilled] = $draft->data['attachment'];
    expect([$owned, $new])->toBe([$existing, $upload])
        ->and($copied)->not->toBe($fileName)
        ->and(Storage::get("$directory/$new"))->toBe('new upload')
        ->and(Storage::get("$directory/$copied"))->toBe('other upload')
        ->and(Storage::get("$directory/$prefilled"))->toBe('shared cover')
        ->and(Storage::get($directory . '/' . $draft->data['signature']))->toBe('signature');
    Storage::assertMissing($tmp);

    app(DeleteFormSubmission::class)->execute($form, $draft->id);
    FormSubmissionFileDeletion::all()->each(fn ($entry): null => (new DeletePendingSubmissionFile($entry->id))->handle());
    expect(Storage::allFiles($directory))->toBe(["$directory/$fileName"])
        ->and(Storage::get("$directory/$fileName"))->toBe('other upload')
        ->and(Storage::get('assets/forms/' . $fileName))->toBe('shared cover');
});

it('keeps completed files when an after-commit callback fails before the job returns', function (): void {
    $form = createFileRollbackForm($this);
    $draft = $form->submissions()->create(['status' => FormSubmission::STATUS_PARTIAL, 'data' => []]);
    $uuid = '550e8400-e29b-41d4-a716-446655440001';
    $tmp = FileUploadPathService::getTmpFileUploadPath($uuid);
    $upload = "receipt_$uuid.pdf";
    Storage::put($tmp, 'new upload');
    $job = new StoreFormSubmissionJob($form, ['submission_id' => $draft->id, 'attachment' => [$upload]]);
    $job->markDraftCompletion();
    $payload = serialize($job);
    Event::listen(FormSubmissionSaved::class, function (): void {
        DB::afterCommit(fn (): never => throw new RuntimeException('after commit'));
    });

    expect(fn (): null => $job->handle())->toThrow(RuntimeException::class, 'after commit');
    unserialize($payload)->handle();

    $directory = FileUploadPathService::getFileUploadPath($form->id);
    expect($draft->refresh()->status)->toBe(FormSubmission::STATUS_COMPLETED)
        ->and($draft->data['attachment'])->toBe([$upload])
        ->and(Storage::allFiles($directory))->toBe(["$directory/$upload"])
        ->and(Storage::get("$directory/$upload"))->toBe('new upload');
    Storage::assertMissing($tmp);
});

it('restores uploads when the enclosing transaction rolls back after the save', function (bool $partial): void {
    $form = createFileRollbackForm($this);
    $uuid = '550e8400-e29b-41d4-a716-446655440001';
    $tmp = FileUploadPathService::getTmpFileUploadPath($uuid);
    Storage::put($tmp, 'new upload');
    $job = new StoreFormSubmissionJob($form, ['is_partial' => $partial, 'attachment' => ["receipt_$uuid.pdf"]]);

    expect(fn (): null => DB::transaction(function () use ($job): void {
        $job->handle();
        throw new RuntimeException('abort enclosing transaction');
    }))->toThrow(RuntimeException::class, 'abort enclosing transaction');

    expect($form->submissions()->count())->toBe(0)
        ->and(Storage::get($tmp))->toBe('new upload')
        ->and(Storage::allFiles(FileUploadPathService::getFileUploadPath($form->id)))->toBeEmpty();
})->with([true, false]);

it('retries a transient failure restoring a move without hiding the original exception', function (): void {
    $form = createFileRollbackForm($this);
    $uuid = '550e8400-e29b-41d4-a716-446655440001';
    $tmp = FileUploadPathService::getTmpFileUploadPath($uuid);
    $upload = "receipt_$uuid.pdf";
    $path = FileUploadPathService::getFileUploadPath($form->id, $upload);
    $disk = Storage::disk();
    $disk->put($tmp, 'new upload');
    Event::listen(FormSubmissionSaved::class, function () use ($disk, $path, $tmp): void {
        Storage::shouldReceive('exists')->with($tmp)->andReturnUsing($disk->exists(...));
        Storage::shouldReceive('move')->with($path, $tmp)->once()->andReturnFalse()->ordered();
        Storage::shouldReceive('move')->with($path, $tmp)->once()->andReturnUsing($disk->move(...))->ordered();
        throw new RuntimeException('aborted save');
    });

    $job = new StoreFormSubmissionJob($form, ['attachment' => [$upload]]);
    expect(fn (): null => $job->handle())->toThrow(RuntimeException::class, 'aborted save');
    expect($form->submissions()->count())->toBe(0)
        ->and($disk->get($tmp))->toBe('new upload')
        ->and($disk->exists($path))->toBeFalse();
});
