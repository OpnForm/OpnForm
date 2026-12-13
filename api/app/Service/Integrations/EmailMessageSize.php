<?php

namespace App\Service\Integrations;

use Aws\Exception\AwsException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Email;

/** One recipient and attempt. Laravel shallow-clones notifications before rendering them. */
final class EmailMessageSize
{
    public const MAX_BYTES = 8_000_000;
    // SES v1 keeps the MIME message, its base64 copy and the URL-encoded POST body in memory.
    // Allow room for those buffers and the SDK's temporary copies during serialization.
    private const SES_MEMORY_FACTOR = 8;

    // Reserve room for the body and headers during selection. The final MIME check is authoritative.
    private int $remaining = self::MAX_BYTES - 64_000;
    public ?int $bytes = null;
    public ?string $exceededLimit = null;
    public bool $hasAttachments = false;
    public int $linkedImages = 0;
    public int $linkedPdfs = 0;

    public function fits(int $bytes): bool
    {
        // Each 57-byte block becomes a 76-character base64 line plus CRLF.
        return $bytes > 0 && intdiv($bytes + 56, 57) * 78 <= $this->remaining;
    }

    public function reserve(int $bytes): bool
    {
        if (!$this->fits($bytes)) {
            return false;
        }

        $this->remaining -= intdiv($bytes + 56, 57) * 78;
        return true;
    }

    public function check(Email $message, ?string $transport = null): void
    {
        $this->hasAttachments = count($message->getAttachments()) > 0;
        $this->bytes = 0;
        foreach ($message->toIterable() as $chunk) {
            $this->bytes += strlen($chunk);
        }
        $this->exceededLimit = null;
        if ($this->bytes > self::MAX_BYTES) {
            $this->exceededLimit = 'budget';
            throw new \LengthException('The encoded notification exceeds 8 MB.');
        }

        $limit = ini_parse_quantity(ini_get('memory_limit'));
        if ($transport === 'ses' && $limit > 0 && memory_get_usage(true) + $this->bytes * self::SES_MEMORY_FACTOR > $limit) {
            $this->exceededLimit = 'memory';
            throw new \LengthException('Insufficient memory to serialize this message for SES.');
        }
    }

    public function details(): array
    {
        return array_filter([
            'mime_bytes' => $this->bytes,
            'linked_images' => $this->linkedImages,
            'linked_pdfs' => $this->linkedPdfs,
        ]);
    }

    public static function isProviderRejection(\Throwable $error): bool
    {
        for ($cause = $error; $cause; $cause = $cause->getPrevious()) {
            if ($cause instanceof AwsException && in_array($cause->getCommand()->getName(), ['SendRawEmail', 'SendEmail'], true)) {
                if ($cause->isConnectionError()) {
                    return false;
                }
                if ($cause->getStatusCode() === 413 || in_array($cause->getAwsErrorCode(), ['MessageTooLarge', 'RequestEntityTooLarge'], true)) {
                    return true;
                }
                return self::mentionsSizeLimit($cause->getAwsErrorMessage() ?? '');
            }

            if ($cause instanceof TransportExceptionInterface && in_array($cause->getCode(), [550, 552, 554], true)) {
                // 552 can also mean that the mailbox is full.
                return preg_match('/\b5\.(?:2\.3|3\.4)\b/', $cause->getMessage()) === 1
                    || self::mentionsSizeLimit($cause->getMessage());
            }
        }

        return false;
    }

    private static function mentionsSizeLimit(string $message): bool
    {
        return preg_match('/\b(?:message|email|payload|request)(?: size| length)? (?:is )?too (?:large|big|long)\b/i', $message) === 1
            || preg_match('/\bmessage (?:size|length) (?:is )?(?:more than|greater than|larger than|exceeds?) (?:the )?(?:\d+|maximum|allowed|limit|fixed)\b/i', $message) === 1
            || preg_match('/\bmessage exceeds (?:the )?(?:fixed )?(?:maximum |allowed )?(?:message )?size\b|\bmessage size(?: limit)? exceeded\b/i', $message) === 1;
    }
}
