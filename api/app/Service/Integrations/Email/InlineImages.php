<?php

namespace App\Service\Integrations\Email;

use App\Service\Storage\BoundedFileReader;
use App\Service\Storage\FileUploadPathService;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

/** Reuse previews and bound storage reads across all recipients of a submission. */
final class InlineImages
{
    private int $remainingAttempts = 32;
    private int $remainingSourceBytes = 64 * 1024 * 1024;
    /** @var array<string, ImagePreview|null> Null means the file could not be previewed. */
    private array $previews = [];
    /** @var array<string, int> Remember only the size of previews that did not fit. */
    private array $requiredBytes = [];
    /** @var array<string, true> */
    private array $missing = [];

    public function __construct(private readonly ?int $formId)
    {
    }

    public function embed(MailMessage $mail, array $fields, MessageSize $size): array
    {
        // MIME parts belong to this message. Repeated references share one part and reservation.
        $parts = [];
        foreach ($fields as $index => $field) {
            if (!is_array($field['email_data'] ?? null)) {
                continue;
            }

            foreach ($field['email_data'] as $key => $file) {
                if (empty($file['is_image'])) {
                    continue;
                }

                $name = $file['file_name'];
                $part = $parts[$name] ?? $this->part($name, $file['label'], $size);
                if ($part) {
                    $parts[$name] = $part;
                    $fields[$index]['email_data'][$key]['inline_cid'] = $part->getContentId();
                } elseif (isset($this->missing[$name])) {
                    $fields[$index]['email_data'][$key]['unavailable'] = true;
                    $size->unavailableImages++;
                } else {
                    $size->linkedImages++;
                }
            }
        }

        if ($parts) {
            $mail->withSymfonyMessage(static function (Email $message) use ($parts): void {
                foreach ($parts as $part) {
                    $message->addPart($part);
                }
            });
        }

        return $fields;
    }

    private function part(string $name, string $label, MessageSize $size): ?DataPart
    {
        if ($name === '' || $this->formId === null || !$size->canPreview($this->requiredBytes[$name] ?? 1)) {
            return null;
        }

        try {
            if (array_key_exists($name, $this->previews)) {
                $preview = $this->previews[$name];
            } elseif ($this->remainingAttempts && $this->remainingSourceBytes) {
                $preview = $this->load($name);
            } else {
                return null;
            }

            if ($preview && !$size->reserve(strlen($preview->contents))) {
                $this->requiredBytes[$name] = strlen($preview->contents);
                return null;
            }
            $this->previews[$name] = $preview;
            if (!$preview) {
                return null;
            }

            return (new DataPart($preview->contents, $label, $preview->mimeType))
                ->asInline()
                ->setContentId(hash('sha256', $this->formId.'|'.$name).'@opnform');
        } catch (\Throwable $exception) {
            report($exception);
            return null;
        }
    }

    private function load(string $name): ?ImagePreview
    {
        $this->remainingAttempts--;
        $path = FileUploadPathService::getFileUploadPath($this->formId, $name);
        if (!Storage::exists($path)) {
            // Only confirmed absence rules out a link. A failed preview can still have an original.
            $this->missing[$name] = true;
            return null;
        }

        $bytes = Storage::size($path);
        if ($bytes <= 0 || $bytes > min(ImagePreview::MAX_SOURCE_BYTES, $this->remainingSourceBytes)) {
            return null;
        }

        $this->remainingSourceBytes -= $bytes;
        $contents = BoundedFileReader::read($path, $bytes);
        return is_string($contents) ? ImagePreview::make($contents) : null;
    }
}
