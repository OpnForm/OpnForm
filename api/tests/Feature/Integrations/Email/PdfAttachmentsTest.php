<?php

use App\Exceptions\PdfNotSupportedException;
use App\Models\Integration\FormIntegrationsEvent;
use App\Models\PdfTemplate;
use App\Service\Pdf\NotificationPdfStore;
use App\Service\Pdf\PdfCacheService;
use App\Service\Storage\FileUploadPathService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\UnableToCheckFileExistence;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToRetrieveMetadata;
use Symfony\Component\Mime\Email;
use Tests\TestHelpers\MemoryHeadroom;
use Tests\TestHelpers\SendsFormEmails;

uses(SendsFormEmails::class);

it('prioritizes selected PDFs and links files outside the encoded email budget', function (int $pdfSize, bool $attachPdf): void {
    $snapshots = Storage::disk('local-notifications');
    $submission = $this->form->submissions()->create(['data' => []]);
    $template = $this->pdfTemplate('photos');
    $path = 'tmp/pdf-output/selected.pdf';
    $this->putSizedFile($path, $pdfSize, '%PDF-1.4');
    $this->mock(PdfCacheService::class)->shouldReceive('getOrGenerateFromTemplate')->once()->andReturn($path);

    $message = MemoryHeadroom::with(128, fn (): Email => $this->deliveredMessage([
        'pdf_template_ids' => [$template->id],
    ], [
        'submission_id' => $submission->id,
        'photos' => [$this->uploadPng('budget-image', 200_000)],
    ]));

    $html = html_entity_decode($message->getHtmlBody());
    expect($html)->toContain('🖼️ budget-image.png')
        ->and($message->getAttachments())->toHaveCount(1);
    $part = $message->getAttachments()[0];
    if ($attachPdf) {
        expect($snapshots->allFiles())->toBeEmpty()
            ->and($part->getContentType())->toBe('application/pdf')
            ->and($part->getFilename())->toEndWith('.pdf')
            ->and(strlen($part->getBody()))->toBe($pdfSize)
            ->and($html)->not->toContain('src="cid:', '/pdf-templates/');
    } else {
        $files = $snapshots->allFiles();
        expect($files)->toHaveCount(1)
            ->and($snapshots->size($files[0]))->toBe($pdfSize)
            ->and($part->getContentType())->toBe('image/png')
            ->and($html)->toContain('src="cid:', '/pdf-templates/'.$template->id.'/email/', 'signature=', '24 hours')
            ->and($html)->not->toContain($submission->refresh()->public_id);
    }
})->with([
    'PDF fits, preview does not' => [5_700_000, true],
    'oversized PDF becomes a signed link' => [11 * 1024 * 1024, false],
]);

it('drops previews before a PDF that fits the final message on its own', function (bool $rejected): void {
    $submission = $this->form->submissions()->create(['data' => []]);
    $template = $this->pdfTemplate('photos');
    Storage::put('tmp/large.pdf', str_repeat('p', 5_400_000));
    Storage::put(FileUploadPathService::getFileUploadPath($this->form->id, $this->photo), str_pad($this->jpeg, 300_000, "\0"));
    $this->mock(PdfCacheService::class)->shouldReceive('getOrGenerateFromTemplate')->once()->andReturn('tmp/large.pdf');
    if ($rejected) {
        $this->responses = [['code' => 'MessageRejected', 'message' => 'Message too large']];
    }

    $event = MemoryHeadroom::with(128, fn (): FormIntegrationsEvent => $this->deliver([
        'pdf_template_ids' => [$template->id],
        'email_content' => str_repeat('body ', 36_000),
    ], ['submission_id' => $submission->id]));

    $recipient = array_values((array) $event->data->email->recipients)[0];
    expect($recipient->status)->toBe('accepted')
        ->and($this->requests)->toHaveCount($rejected ? 2 : 1)
        ->and(strlen($this->requests[0]))->toBeLessThanOrEqual(8_000_000)
        ->and(substr_count($this->requests[0], 'Content-Type: application/pdf'))->toBe(1)
        ->and(substr_count($this->requests[0], 'Content-Type: image/jpeg'))->toBe(0)
        ->and(quoted_printable_decode(strstr($this->requests[0], 'Content-Type: application/pdf', true)))
        ->toContain('photo.jpg')->not->toContain('cid:', '/pdf-templates/')
        ->and($recipient->linked_images)->toBe(1)
        ->and($recipient->linked_pdfs ?? 0)->toBe((int) $rejected)
        ->and($recipient->mime_bytes)->toBe(strlen($this->requests[(int) $rejected]))
        ->and($recipient->size_fallback->cause)->toBe($rejected ? 'provider' : 'budget');
    if ($rejected) {
        expect($recipient->size_fallback->original_bytes)->toBe(strlen($this->requests[0]))
            ->and(quoted_printable_decode($this->requests[1]))->toContain('/pdf-templates/', 'photo.jpg')
            ->not->toContain('Content-Type: application/pdf');
    } else {
        expect($recipient->size_fallback->original_bytes)->toBeGreaterThan(8_000_000)
            ->and(Storage::disk('local-notifications')->files('email-pdfs'))->toBeEmpty();
    }
})->with(['accepted PDF' => [false], 'provider requires links' => [true]]);

it('replaces the PDF and previews before contacting SES', function (int $headroom, string $cause): void {
    $submission = $this->form->submissions()->create(['data' => []]);
    $template = PdfTemplate::create([
        'form_id' => $this->form->id, 'name' => 'Report', 'filename' => 'report.pdf', 'original_filename' => 'report.pdf',
        'file_path' => 'pdf-templates/report.pdf', 'file_size' => 5_700_000, 'page_count' => 1,
    ]);
    Storage::put('tmp/report.pdf', str_repeat('p', 5_700_000));
    $cache = $this->mock(PdfCacheService::class);
    $cache->shouldReceive('getOrGenerateFromTemplate')->once()->andReturn('tmp/report.pdf');
    $event = MemoryHeadroom::with($headroom, fn (): FormIntegrationsEvent => $this->deliver([
        'pdf_template_ids' => [$template->id],
        'email_content' => 'Start of message '.str_repeat('body ', 50_000).'end of message',
    ], ['submission_id' => $submission->id]));

    $recipient = array_values((array) $event->data->email->recipients)[0];
    expect($this->requests)->toHaveCount(1)
        ->and($recipient->size_fallback->cause)->toBe($cause)
        ->and($recipient->mime_bytes)->toBe(strlen($this->requests[0]))->toBeLessThanOrEqual(8_000_000)
        ->and($recipient->linked_pdfs)->toBe(1)
        ->and($recipient->linked_images)->toBe(1);
    if ($cause === 'memory') {
        expect($recipient->size_fallback->original_bytes)->toBeNull();
    } else {
        expect($recipient->size_fallback->original_bytes)->toBeGreaterThan(8_000_000);
    }
    $decoded = html_entity_decode(quoted_printable_decode($this->requests[0]));
    expect($decoded)->toContain('Start of message', 'end of message', 'photo.jpg', '/pdf-templates/')
        ->not->toContain('Content-Type: application/pdf', 'Content-Type: image/jpeg', 'cid:');
    $plain = strstr(quoted_printable_decode($this->requests[0]), 'Content-Type: text/html', true);
    expect($plain)->toContain('photo.jpg', '/submissions/file', '/pdf-templates/', '&signature=');
    preg_match('/href="([^"]+\/pdf-templates\/[^"]+)"/', $decoded, $matches);
    $this->actingAsGuest();
    $pdf = $this->get($matches[1])->assertOk()->assertHeader('content-type', 'application/pdf');
    expect(strlen($pdf->streamedContent()))->toBe(5_700_000);
    $this->travel(25)->hours();
    $this->get($matches[1])->assertForbidden();
    NotificationPdfStore::pruneExpired();
    expect(Storage::disk('local-notifications')->files('email-pdfs'))->toBeEmpty();
    Storage::assertExists('tmp/report.pdf');
})->with([
    'exact MIME measurement exceeds the budget' => [128, 'budget'],
    'insufficient memory for MIME encoding' => [32, 'memory'],
]);

it('records a missing PDF while delivering the rest of the notification', function (string $missing): void {
    $submission = $this->form->submissions()->create(['data' => []]);
    $template = PdfTemplate::create([
        'form_id' => $this->form->id, 'name' => 'Report', 'filename' => 'report.pdf', 'original_filename' => 'report.pdf',
        'file_path' => 'pdf-templates/report.pdf', 'file_size' => 100, 'page_count' => 1,
    ]);
    $cache = $this->mock(PdfCacheService::class);
    if ($missing === 'template') {
        $template->delete();
    }
    if ($missing === 'file') {
        $cache->shouldReceive('getOrGenerateFromTemplate')->once()->andReturn('tmp/missing.pdf');
    } else {
        $cache->shouldNotReceive('getOrGenerateFromTemplate');
    }
    $event = $this->deliver(['pdf_template_ids' => [$template->id]], $missing === 'submission' ? [] : ['submission_id' => $submission->id]);

    $recipient = array_values((array) $event->data->email->recipients)[0];
    expect($recipient->status)->toBe('accepted')
        ->and($recipient->unavailable_pdfs)->toBe(1)
        ->and($this->requests)->toHaveCount(1)
        ->and($this->requests[0])->not->toContain('/pdf-templates/');
})->with(['file', 'template', 'submission']);

it('never caches a partial PDF when a known image cannot be read', function (string $failure): void {
    Exceptions::fake();
    $template = $this->pdfTemplate('photos');
    $submission = $this->form->submissions()->create(['data' => ['photos' => [$this->photo]]]);
    $path = FileUploadPathService::getFileUploadPath($this->form->id, $this->photo);
    $disk = Storage::disk();
    Storage::shouldReceive('readStream')->with($template->file_path)->once()->andReturn($disk->readStream($template->file_path));
    if ($failure === 'exists') {
        Storage::shouldReceive('exists')->with($path)->once()->andThrow(UnableToCheckFileExistence::forLocation($path));
        Storage::shouldReceive('exists')->with('assets/forms/'.$this->photo)->once()->andReturnFalse();
    } else {
        Storage::shouldReceive('exists')->with($path)->once()->andReturnTrue();
        if ($failure === 'size') {
            Storage::shouldReceive('size')->with($path)->once()->andThrow(UnableToRetrieveMetadata::fileSize($path));
        } else {
            Storage::shouldReceive('size')->with($path)->once()->andReturn(strlen($this->jpeg));
            Storage::shouldReceive('readStream')->with($path)->once()->andThrow(UnableToReadFile::fromLocation($path));
        }
    }
    Storage::shouldReceive('put')->never();

    $event = $this->deliver(['pdf_template_ids' => [$template->id], 'embed_uploaded_images' => false], [
        'submission_id' => $submission->id,
    ]);

    Exceptions::assertReported(PdfNotSupportedException::class);
    $recipient = array_values((array) $event->data->email->recipients)[0];
    expect($recipient->status)->toBe('accepted')
        ->and($recipient->unavailable_pdfs)->toBe(1)
        ->and($this->requests)->toHaveCount(1)
        ->and(quoted_printable_decode($this->requests[0]))->toContain('photo.jpg')
        ->not->toContain('Content-Type: application/pdf', '/pdf-templates/');
})->with(['exists', 'size', 'stream']);

it('sends the notification even when an image is too large to generate its PDF', function (string $ext, int $width, int $height, int $headroom, bool $fits): void {
    $photo = 'photo_'.Str::uuid().'.'.$ext;
    MemoryHeadroom::with(64, function () use ($ext, $width, $height, $photo): void {
        ob_start();
        if ($ext === 'gif') {
            $image = imagecreate($width, $height);
            imagecolorallocate($image, 20, 40, 60);
            imagegif($image);
        } else {
            $image = imagecreatetruecolor($width, $height);
            imagesavealpha($image, true);
            imagepng($image);
        }
        Storage::put(FileUploadPathService::getFileUploadPath($this->form->id, $photo), ob_get_clean());
    });

    $template = $this->pdfTemplate('photos');
    $submission = $this->form->submissions()->create(['data' => ['photos' => [$photo]]]);
    $event = MemoryHeadroom::with($headroom, fn (): FormIntegrationsEvent => $this->deliver([
        'pdf_template_ids' => [$template->id],
    ], ['submission_id' => $submission->id, 'photos' => [$photo]]));

    $recipient = array_values((array) $event->data->email->recipients)[0];
    $generated = Storage::files('tmp/pdf-output');
    expect($recipient->status)->toBe('accepted')
        ->and($recipient->unavailable_pdfs ?? 0)->toBe($fits ? 0 : 1)
        ->and($this->requests)->toHaveCount(1)
        ->and(quoted_printable_decode($this->requests[0]))->toContain('photo.'.$ext, 'signature=')
        ->and(substr_count($this->requests[0], 'Content-Type: application/pdf'))->toBe((int) $fits)
        ->and($generated)->toHaveCount((int) $fits);
    if ($fits) {
        expect(Storage::get($generated[0]))->toContain('/Width '.$width, '/Height '.$height, $ext === 'gif' ? '/Indexed' : '/SMask');
    }
})->with([
    'small transparent PNG' => ['png', 200, 150, 24, true],
    'large transparent PNG' => ['png', 2400, 1800, 24, false],
    'large indexed GIF' => ['gif', 4096, 3072, 128, true],
    'too little memory to convert a GIF' => ['gif', 4096, 3072, 24, false],
]);

it('keeps colliding PDF names distinct on attachments, in both email bodies and on download', function (): void {
    $this->form->update(['title' => 'Application']);
    $submission = $this->form->submissions()->create(['data' => []]);
    $ids = [];
    foreach (['Insurance', 'Approval', 'Payment'] as $name) {
        $template = $this->pdfTemplate('photos');
        $template->update(['name' => $name]);
        $ids[$name] = $template->id;
        Storage::put("tmp/$name.pdf", "%PDF-1.4 $name");
    }
    $this->mock(PdfCacheService::class)->shouldReceive('getOrGenerateFromTemplate')->times(3)
        ->andReturnUsing(static fn ($form, $submission, PdfTemplate $template): string => "tmp/{$template->name}.pdf");
    $templateQueries = 0;
    DB::listen(static function (QueryExecuted $query) use (&$templateQueries): void {
        if (str_contains($query->sql, 'pdf_templates')) {
            $templateQueries++;
        }
    });

    // The user's order, not the database order, determines the filename suffixes.
    $this->responses = [['code' => 'MessageRejected', 'message' => 'Message too large']];
    $event = $this->deliver([
        'pdf_template_ids' => [$ids['Payment'], (string) $ids['Insurance'], $ids['Approval']],
        'include_submission_data' => false,
        'send_to' => "first@example.com\nsecond@example.com",
    ], ['submission_id' => $submission->id]);

    expect($event->status)->toBe('accepted')
        ->and($this->requests)->toHaveCount(3)
        ->and($templateQueries)->toBeLessThanOrEqual(3)
        ->and(substr_count($this->requests[2], 'Content-Type: application/pdf'))->toBe(3);
    $decoded = html_entity_decode(quoted_printable_decode($this->requests[1]));
    expect($decoded)->not->toContain('Payment', 'Insurance', 'Approval');
    preg_match_all('/href="([^"]+\/pdf-templates\/[^"]+)"/', $decoded, $matches);
    expect($matches[1])->toHaveCount(3);
    foreach (['Payment', 'Insurance', 'Approval'] as $index => $content) {
        $suffix = $index === 0 ? '' : '-'.($index + 1);
        $filename = "application-{$submission->id}{$suffix}.pdf";
        expect($this->requests[0])->toContain($filename)
            ->and($this->requests[2])->toContain($filename)
            ->and(substr_count($decoded, "Download $filename"))->toBe(2);
        expect($this->get($matches[1][$index])->assertOk()->assertDownload($filename)->streamedContent())->toBe("%PDF-1.4 $content");
    }
});
