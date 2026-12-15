<?php

use App\Models\PdfTemplate;
use App\Service\Pdf\NotificationPdfStore;
use App\Service\Pdf\PdfCacheService;
use App\Service\Pdf\PdfGeneratorService;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Filesystem\LocalFilesystemAdapter;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\DirectoryListing;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\UnableToDeleteFile;
use setasign\Fpdi\PdfParser\PdfParser;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\PdfReader\PdfReader;
use Tests\TestHelpers\SendsFormEmails;

uses(SendsFormEmails::class);

it('uses the queued answers for both the attached and linked PDF after a submission edit', function (): void {
    $this->form->update(['properties' => [
        ['id' => 'contact', 'name' => 'Contact', 'type' => 'email'],
        ['id' => 'answer', 'name' => 'Answer', 'type' => 'text'],
    ]]);
    $template = $this->pdfTemplate('answer');
    $submission = $this->form->submissions()->create(['data' => ['contact' => 'first@example.com', 'answer' => 'OriginalAnswer']]);
    $queued = $submission->data + ['submission_id' => $submission->id];
    $submission->updateQuietly(['data' => ['contact' => 'later@example.com', 'answer' => 'RevisedAnswer']]);

    $this->responses = [['code' => 'MessageRejected', 'message' => 'Message too large']];
    $event = $this->deliver([
        'send_to' => '<span mention="true" mention-field-id="contact">Contact</span>',
        'pdf_template_ids' => [$template->id],
    ], $queued);

    expect($event->status)->toBe('accepted')->and($this->requests)->toHaveCount(2);
    $decoded = html_entity_decode(quoted_printable_decode($this->requests[1]));
    expect($decoded)->toContain('To: first@example.com', 'OriginalAnswer')
        ->not->toContain('later@example.com', 'RevisedAnswer');
    preg_match('/href="([^"]+\/pdf-templates\/[^"]+)"/', $decoded, $matches);

    $generated = Storage::files('tmp/pdf-output');
    expect($generated)->toHaveCount(1);
    $this->travel(2)->hours();
    $this->artisan('schedule:test', ['--name' => 'prune-pdf-cache'])->assertSuccessful();
    Storage::assertMissing($generated[0]);

    $this->actingAsGuest();
    $pdf = $this->get($matches[1])->assertOk()->streamedContent();
    expect(str_replace("\r\n", '', $this->requests[0]))->toContain(base64_encode($pdf));
    $reader = new PdfReader(new PdfParser(StreamReader::createByString($pdf)));
    expect($reader->getPage(1)->getContentStream())->toContain('OriginalAnswer')->not->toContain('RevisedAnswer');
    expect($submission->fresh()->data['answer'])->toBe('RevisedAnswer');
});

it('keeps worker PDFs readable by PHP-FPM outside the served local disk', function (): void {
    Storage::fake('local', ['visibility' => 'public', 'directory_visibility' => 'public', 'serve' => true]);
    $submission = $this->form->submissions()->create(['data' => []]);
    $template = $this->pdfTemplate('photos');
    $source = app(PdfGeneratorService::class)->generateFromTemplate($this->form, $submission, $template);
    $url = NotificationPdfStore::createLink($submission, $template, $source, 'report.pdf');

    $disk = Storage::disk('local-notifications');
    $snapshot = collect($disk->files('email-pdfs'))->sole();
    Storage::assertMissing($snapshot);
    expect($disk->getVisibility($snapshot))->toBe('private')
        ->and(fileperms($disk->path($snapshot)) & 0777)->toBe(0640)
        ->and(config('filesystems.disks.local-notifications.serve', false))->toBeFalse();
    $this->actingAsGuest();
    expect($this->get($url)->assertOk()->streamedContent())->toBe(Storage::get($source));
});

it('does not send a dead download link when the private copy fails', function (bool $rejected): void {
    Exceptions::fake();
    $disk = Mockery::mock(LocalFilesystemAdapter::class);
    $disk->shouldReceive('putFileAs')->once()->andReturnFalse();
    Storage::set('local-notifications', $disk);
    $submission = $this->form->submissions()->create(['data' => []]);
    $template = $this->pdfTemplate('photos');
    $this->putSizedFile('tmp/report.pdf', $rejected ? 10_000 : 9_000_000, '%PDF-1.4');
    $this->mock(PdfCacheService::class)->shouldReceive('getOrGenerateFromTemplate')->once()->andReturn('tmp/report.pdf');
    if ($rejected) {
        $this->responses = [['code' => 'MessageRejected', 'message' => 'Message too large']];
    }

    $event = $this->deliver([
        'pdf_template_ids' => [$template->id],
        'include_submission_data' => !$rejected,
    ], ['submission_id' => $submission->id]);

    Exceptions::assertReported(RuntimeException::class);
    $recipient = collect($event->data->email->recipients)->sole();
    expect($recipient->status)->toBe('accepted')
        ->and($recipient->unavailable_pdfs)->toBe(1)
        ->and($recipient->linked_pdfs ?? 0)->toBe(0)
        ->and($recipient->linked_images ?? 0)->toBe(0)
        ->and($this->requests)->toHaveCount($rejected ? 2 : 1);
    $message = quoted_printable_decode(end($this->requests));
    expect($message)->not->toContain('/pdf-templates/', 'Content-Type: application/pdf');
    if ($rejected) {
        expect($recipient->size_fallback->cause)->toBe('provider')
            ->and($this->requests[0])->toContain('Content-Type: application/pdf')
            ->and($message)->not->toContain('/submissions/file/');
    } else {
        expect($message)->toContain('photo.jpg');
    }
})->with(['PDF too large locally' => false, 'provider rejected the only attachment' => true]);

it('limits the fallback link to the original PDF without sharing edit access or later revisions', function (): void {
    $this->form->update(['editable_submissions' => true]);
    $submission = $this->form->submissions()->create(['data' => [], 'public_id' => (string) Str::uuid()]);
    $template = PdfTemplate::create([
        'form_id' => $this->form->id, 'name' => 'Original', 'filename' => 'original.pdf', 'original_filename' => 'original.pdf',
        'filename_pattern' => 'original', 'file_path' => 'pdf-templates/original.pdf', 'file_size' => 100, 'page_count' => 1,
    ]);
    Storage::put('tmp/original.pdf', '%PDF-1.4 original');
    $this->mock(PdfCacheService::class)->shouldReceive('getOrGenerateFromTemplate')->once()->andReturn('tmp/original.pdf');
    $this->responses = [['code' => 'MessageRejected', 'message' => 'Message too large']];
    $event = $this->deliver([
        'pdf_template_ids' => [$template->id], 'link_edit_submission' => false, 'include_submission_data' => false,
    ], ['submission_id' => $submission->id]);

    expect($event->status)->toBe('accepted')->and($this->requests)->toHaveCount(2)
        ->and($this->requests[0])->toContain('Content-Type: application/pdf');
    $decoded = html_entity_decode(quoted_printable_decode($this->requests[1]));
    expect($decoded)->not->toContain($submission->public_id, 'Content-Type: application/pdf', 'photo.jpg');
    preg_match('/href="([^"]+\/pdf-templates\/[^"]+)"/', $decoded, $matches);
    $url = $matches[1];
    expect($url)->toContain('/email/', 'signature=');
    $disk = Storage::disk('local-notifications');
    expect($disk->getVisibility(collect($disk->files('email-pdfs'))->sole()))->toBe('private');

    $submission->updateQuietly(['data' => ['new' => 'A later revision']]);
    $template->update(['filename_pattern' => 'revised', 'zone_mappings' => [['field_id' => 'new']]]);
    Storage::delete('tmp/original.pdf');
    $this->actingAsGuest();
    $this->travel(2)->hours();
    NotificationPdfStore::pruneExpired();
    $this->get($url.'&extra=value')->assertForbidden();
    $download = $this->get($url)->assertOk()->assertDownload('original.pdf');
    expect($download->streamedContent())->toBe('%PDF-1.4 original');

    $event->integration->updateQuietly(['data' => ['pdf_template_ids' => []]]);
    expect($template->isInUse())->toBeFalse();
    $template->delete();
    expect($this->get($url)->assertOk()->streamedContent())->toBe('%PDF-1.4 original');
    $this->form->deleteQuietly();
    $this->get($url)->assertNotFound();
    $this->form->restoreQuietly();
    $submission->deleteQuietly();
    $this->get($url)->assertNotFound();
});

it('prunes other expired PDFs if one deletion fails and retries the remaining file on the next run', function (): void {
    Exceptions::fake();
    $snapshot = fn (int $offset): string => 'email-pdfs/'.now()->addHours($offset)->timestamp.'-'.Str::uuid().'.pdf';
    $first = $snapshot(-2);
    $second = $snapshot(-1);
    $live = $snapshot(1);
    $driver = Mockery::mock(FilesystemOperator::class);
    $disk = Mockery::mock(FilesystemAdapter::class);
    Storage::shouldReceive('disk')->twice()->andReturn($disk);
    $disk->shouldReceive('getDriver')->twice()->andReturn($driver);
    $driver->shouldReceive('listContents')->with('email-pdfs')->twice()->andReturn(
        new DirectoryListing([new FileAttributes($first), new FileAttributes($second), new FileAttributes($live)]),
        new DirectoryListing([new FileAttributes($first), new FileAttributes($live)]),
    );
    $driver->shouldReceive('delete')->with($first)->once()->ordered()->andThrow(UnableToDeleteFile::atLocation($first));
    $driver->shouldReceive('delete')->with($second)->once()->ordered();
    $driver->shouldReceive('delete')->with($first)->once()->ordered();

    NotificationPdfStore::pruneExpired();
    Exceptions::assertReported(UnableToDeleteFile::class);
    NotificationPdfStore::pruneExpired();
});
