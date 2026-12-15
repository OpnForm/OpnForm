<?php

namespace App\Service\Pdf;

use App\Models\Forms\Form;
use App\Models\Forms\FormSubmission;
use App\Models\PdfTemplate;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Filesystem\LocalFilesystemAdapter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use League\Flysystem\UnableToDeleteFile;

/** Reuse the same generated document across recipients and any links-only retry. */
final class EmailPdf
{
    private const string DIRECTORY = 'email-pdfs';

    public readonly string $name;
    public readonly string $path;
    private ?string $url = null;

    public function __construct(
        private readonly Form $form,
        private readonly FormSubmission $submission,
        private readonly PdfTemplate $template,
        array $usedNames = [],
    ) {
        abort_unless($template->form_id === $form->id && $submission->form_id === $form->id, 404);
        // The default filename contains only the form and submission, so different
        // templates can resolve to the same name. Keep names stable across retries.
        $name = $template->resolveFilename($form, $submission);
        $stem = pathinfo($name, PATHINFO_FILENAME);
        $usedNames = array_map(strtolower(...), $usedNames);
        for ($suffix = 2; in_array(strtolower($name), $usedNames, true); $suffix++) {
            $name = $stem . '-' . $suffix . '.pdf';
        }
        $this->name = $name;
        $this->path = app(PdfCacheService::class)->getOrGenerateFromTemplate(
            $form,
            $submission,
            $template,
            app(PdfGeneratorService::class),
        );
    }

    public function downloadUrl(): string
    {
        if ($this->url !== null) {
            return $this->url;
        }

        // The generation cache lasts only an hour. Retain the exact bytes that
        // would have been attached, never a later revision of this submission.
        $expires = now()->addHours(24);
        $file = (string) Str::uuid();
        $path = self::snapshotPath($file, $expires->timestamp);
        $disk = self::snapshotDisk();
        if ($disk instanceof LocalFilesystemAdapter) {
            $disk->putFileAs('', Storage::path($this->path), $path, 'private');
        } else {
            // Copy inside object storage without downloading the PDF into the worker.
            $disk->getDriver()->copy($this->path, $path, ['visibility' => 'private']);
        }

        return $this->url = URL::temporaryPublicSignedRoute('open.forms.pdf-templates.download-email', $expires, [
            'form' => $this->form->id,
            'pdfTemplate' => $this->template->id,
            'file' => $file,
            'name' => $this->name,
            // The public submission ID can also grant edit access. Never put it in a PDF link.
            'record' => Crypt::encryptString((string) $this->submission->id),
        ]);
    }

    public static function snapshotDisk(): FilesystemAdapter
    {
        $disk = Storage::disk();
        return $disk instanceof LocalFilesystemAdapter ? Storage::disk('local-notifications') : $disk;
    }

    public static function snapshotPath(string $file, int $expires): string
    {
        return self::DIRECTORY."/$expires-$file.pdf";
    }

    public static function pruneExpired(): void
    {
        $disk = self::snapshotDisk()->getDriver();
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
