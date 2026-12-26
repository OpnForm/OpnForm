<?php

namespace App\Service\Integrations\Email;

use Illuminate\Notifications\Messages\MailMessage;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

/** A single recipient's mail, shared across Laravel's notification clones. */
final class InlineImages
{
    private ?MailMessage $fallback = null;

    public function __construct(private readonly ImagePreviewCache $previews)
    {
    }

    public function fallback(): ?MailMessage
    {
        return $this->fallback;
    }

    public function embed(MailMessage $mail, int $pdfBytes): MailMessage
    {
        $this->fallback = null;
        // Allow for headers and text up front. The rendered MIME size is authoritative.
        $remaining = MessageSize::PREVIEW_BUDGET - 64_000 - MessageSize::encodedBytes($pdfBytes);
        if ($remaining <= 0) {
            return $mail;
        }

        $fields = $mail->viewData['fields'];
        $formId = $mail->viewData['form']->id;
        $parts = [];
        foreach ($fields as $index => $field) {
            if (!isset($field['value']) || !is_array($field['email_data'] ?? null)) {
                continue;
            }
            foreach ($field['email_data'] as $key => $file) {
                if (empty($file['is_image']) || empty($file['file_name']) || empty($file['signed_url'])) {
                    continue;
                }

                $name = $file['file_name'];
                if (!isset($parts[$name])) {
                    if ($remaining < MessageSize::encodedBytes(1) || !($preview = $this->previews->get($name))) {
                        continue;
                    }
                    $bytes = MessageSize::encodedBytes(strlen($preview->contents));
                    if ($bytes > $remaining) {
                        continue;
                    }
                    $remaining -= $bytes;
                    $parts[$name] = (new DataPart($preview->contents, $file['label'] ?? $name, $preview->mimeType))
                        ->asInline()
                        ->setContentId(hash('sha256', $formId.'|'.$name).'@opnform');
                }

                $fields[$index]['email_data'][$key]['inline_cid'] = $parts[$name]->getContentId();
            }
        }

        if ($parts === []) {
            return $mail;
        }

        // Keep the original links, body and PDF bytes for either fallback. No regeneration or extra storage.
        $withPreviews = clone $mail;
        $withPreviews->viewData['fields'] = $fields;

        return $withPreviews->withSymfonyMessage(function (Email $message) use ($mail, $parts): void {
            $candidate = clone $message;
            foreach ($parts as $part) {
                $candidate->addPart($part);
            }
            if (!MessageSize::fitsWithPreviews($candidate)) {
                $message->html((string) $mail->render());
                return;
            }

            foreach ($parts as $part) {
                $message->addPart($part);
            }
            $this->fallback = $mail;
        });
    }
}
