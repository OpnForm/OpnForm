<?php

namespace App\Service\Integrations;

use App\Support\MemoryLimit;
use Aws\Exception\AwsException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Email;

/** One recipient and attempt. Laravel shallow-clones notifications before rendering them. */
final class EmailMessageSize
{
    public const int MAX_BYTES = 8_000_000;
    // SES v1 keeps the MIME message, its base64 copy and the URL-encoded POST body in memory.
    // Allow room for those buffers and the SDK's temporary copies during serialization.
    private const int SES_MEMORY_FACTOR = 8;

    // Reserve room for the body and headers during selection. The final MIME check is authoritative.
    private int $remaining = self::MAX_BYTES - 64_000;
    public ?int $bytes = null;
    public ?string $exceededLimit = null;
    public bool $hasAttachments = false;
    public bool $hasPdfsAndPreviews = false;
    public int $linkedImages = 0;
    public int $linkedPdfs = 0;
    public int $unavailablePdfs = 0;

    public function __construct(public readonly ?array $previewFallback = null)
    {
    }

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
        $attachments = $message->getAttachments();
        $this->hasAttachments = count($attachments) > 0;
        $this->bytes = null;
        $this->exceededLimit = null;

        // Symfony encodes one complete part at a time even with toIterable().
        // Quoted-printable text can triple in size before line-ending normalization
        // and temporary copies. Base64 keeps the encoded, wrapped and trimmed copies.
        $encodingMemory = 0;
        foreach ([$message->getTextBody(), $message->getHtmlBody()] as $body) {
            if (is_string($body)) {
                $encodingMemory = max($encodingMemory, strlen($body) * 12);
            }
        }
        foreach ($attachments as $part) {
            $encodingMemory = max($encodingMemory, strlen($part->getBody()) * 5);
        }
        if (!MemoryLimit::allows($encodingMemory + 2 * 1024 * 1024)) {
            $this->exceededLimit = 'memory';
            throw new \LengthException('Insufficient memory to encode this message.');
        }

        $this->bytes = 0;
        foreach ($message->toIterable() as $chunk) {
            $this->bytes += strlen($chunk);
        }
        if ($this->bytes > self::MAX_BYTES) {
            $this->exceededLimit = 'budget';
            throw new \LengthException('The encoded notification exceeds 8 MB.');
        }

        if ($transport === 'ses' && !MemoryLimit::allows($this->bytes * self::SES_MEMORY_FACTOR)) {
            $this->exceededLimit = 'memory';
            throw new \LengthException('Insufficient memory to serialize this message for SES.');
        }
    }

    public function fallbackDetails(): array
    {
        return [
            'cause' => $this->exceededLimit ?? 'provider',
            'original_bytes' => $this->bytes,
            'at' => now()->toIso8601String(),
        ];
    }

    public function details(): array
    {
        return array_filter([
            'size_fallback' => $this->previewFallback,
            'mime_bytes' => $this->bytes,
            'linked_images' => $this->linkedImages,
            'linked_pdfs' => $this->linkedPdfs,
            'unavailable_pdfs' => $this->unavailablePdfs,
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
                // Symfony wraps the raw reply. Only the leading enhanced code is
                // authoritative, never digits in a host, address or diagnostic.
                $reply = $cause->getMessage();
                if (preg_match('/(?:^|, with message ")(?:550|552|554)[ -]+([245]\.\d{1,3}\.\d{1,3})(?=\s|"|$)/', $reply, $matches)
                    && $matches[1] !== '5.0.0') {
                    return in_array($matches[1], ['5.2.3', '5.3.4'], true);
                }

                return self::mentionsSizeLimit($reply);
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
