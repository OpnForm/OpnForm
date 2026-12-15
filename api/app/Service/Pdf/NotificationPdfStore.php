<?php

namespace App\Service\Pdf;

use App\Models\Forms\FormSubmission;
use App\Models\PdfTemplate;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Filesystem\LocalFilesystemAdapter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use League\Flysystem\UnableToDeleteFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Private, expiring copies of the files offered in notification emails. */
final class NotificationPdfStore
{
    private const string DIRECTORY = 'email-pdfs';

    public static function createLink(FormSubmission $submission, PdfTemplate $template, string $source, string $name): string
    {
        abort_unless($submission->form_id === $template->form_id, 404);

        // The generation cache lasts only an hour. Retain the exact bytes that
        // would have been attached, never a later revision of this submission.
        $expires = now()->addHours(24);
        $file = (string) Str::uuid();
        $path = self::path($file, $expires->timestamp);
        $disk = self::disk();
        if ($disk instanceof LocalFilesystemAdapter) {
            if (!$disk->putFileAs('', Storage::path($source), $path, 'private')) {
                throw new \RuntimeException('Could not save the notification PDF.');
            }
        } else {
            // Copy inside object storage without downloading the PDF into the worker.
            $disk->getDriver()->copy($source, $path, ['visibility' => 'private']);
        }

        return URL::temporaryPublicSignedRoute('open.forms.pdf-templates.download-email', $expires, [
            'form' => $template->form_id,
            'pdfTemplate' => $template->id,
            'file' => $file,
            'name' => $name,
            // The public submission ID can also grant edit access. Never put it in a PDF link.
            'record' => Crypt::encryptString((string) $submission->id),
        ]);
    }

    public static function download(string $file, int $expires, string $name): StreamedResponse
    {
        $path = self::path($file, $expires);
        $disk = self::disk();
        abort_unless($disk->exists($path), 404);

        return $disk->download($path, $name, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private static function disk(): FilesystemAdapter
    {
        $disk = Storage::disk();
        return $disk instanceof LocalFilesystemAdapter ? Storage::disk('local-notifications') : $disk;
    }

    private static function path(string $file, int $expires): string
    {
        return self::DIRECTORY."/$expires-$file.pdf";
    }

    public static function pruneExpired(): void
    {
        $disk = self::disk()->getDriver();
        $now = now()->timestamp;
        foreach ($disk->listContents(self::DIRECTORY) as $entry) {
            if ($entry->isFile() && preg_match('/^(\d+)-[a-f0-9-]+\.pdf$/', basename($entry->path()), $matches)
                && (int) $matches[1] < $now) {
                try {
                    $disk->delete($entry->path());
                } catch (UnableToDeleteFile $e) {
                    // Leave this file for the next run and continue pruning the others.
                    report($e);
                }
            }
        }
    }
}
