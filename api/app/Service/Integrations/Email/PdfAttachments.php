<?php

namespace App\Service\Integrations\Email;

use App\Events\Forms\FormSubmitted;
use App\Models\Forms\FormSubmission;
use App\Models\PdfTemplate;
use App\Service\Pdf\NotificationPdfStore;
use App\Service\Pdf\PdfCacheService;
use App\Service\Pdf\PdfGeneratorService;
use App\Service\Storage\BoundedFileReader;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;

/** Reuse generated files and signed URLs across recipients, never attachment buffers. */
final class PdfAttachments
{
    public const int MAX_COUNT = 3;

    /** @var array<int, array{name: string, path: string, url?: string}> */
    private array $documents = [];

    public function __construct(private readonly FormSubmitted $event)
    {
    }

    /** @return list<array{name: string, url: string}> Links for PDFs that did not fit. */
    public function attach(MailMessage $mail, MessageSize $size, array $templateIds): array
    {
        if ($templateIds === []) {
            return [];
        }

        $ids = array_unique(array_slice($templateIds, 0, self::MAX_COUNT));
        $form = $this->event->form;
        $submissionId = $this->event->data['submission_id'] ?? null;
        $submission = $submissionId ? $form->submissions()->find($submissionId) : null;
        if (!$submission) {
            $size->unavailablePdfs = count($ids);
            return [];
        }

        // An edit may have changed both answers and recipient while the event was queued.
        // Use the same answers as the email without writing them back to the submission.
        $submission->data = Arr::except($this->event->data, ['submission_id']);
        $templates = $form->pdfTemplates()->whereKey($ids)->get()->keyBy('id');
        $links = [];
        foreach ($ids as $id) {
            $template = $templates->get($id);
            if (!$template) {
                $size->unavailablePdfs++;
                continue;
            }

            try {
                $this->documents[$id] ??= $this->generate($submission, $template);
                $document = $this->documents[$id];
                $contents = $this->readAttachment($document['path'], $size);
                if ($contents !== null) {
                    $mail->attachData($contents, $document['name'], ['mime' => 'application/pdf']);
                    continue;
                }

                $this->documents[$id]['url'] ??= NotificationPdfStore::createLink(
                    $submission,
                    $template,
                    $document['path'],
                    $document['name']
                );
                $links[] = ['name' => $document['name'], 'url' => $this->documents[$id]['url']];
            } catch (\Throwable $e) {
                $size->unavailablePdfs++;
                report($e);
            }
        }

        $size->linkedPdfs = count($links);
        return $links;
    }

    /** @return array{name: string, path: string} */
    private function generate(FormSubmission $submission, PdfTemplate $template): array
    {
        $form = $this->event->form;
        $name = $template->resolveFilename($form, $submission);
        // Different templates may use the same default name for this submission.
        $stem = pathinfo($name, PATHINFO_FILENAME);
        $used = array_map(strtolower(...), array_column($this->documents, 'name'));
        for ($suffix = 2; in_array(strtolower($name), $used, true); $suffix++) {
            $name = $stem . '-' . $suffix . '.pdf';
        }

        return [
            'name' => $name,
            'path' => app(PdfCacheService::class)->getOrGenerateFromTemplate(
                $form,
                $submission,
                $template,
                app(PdfGeneratorService::class)
            ),
        ];
    }

    private function readAttachment(string $path, MessageSize $size): ?string
    {
        if (!$size->fits()) {
            return null;
        }

        $bytes = Storage::size($path);
        if (!$size->fits($bytes)) {
            return null;
        }

        $contents = BoundedFileReader::read($path, $bytes);
        return $contents !== null && $size->reserve(strlen($contents)) ? $contents : null;
    }
}
