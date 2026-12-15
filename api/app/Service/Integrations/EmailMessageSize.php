<?php

namespace App\Service\Integrations;

use App\Support\MemoryLimit;
use Symfony\Component\Mime\Email;

/** One recipient and attempt. Laravel shallow-clones notifications before rendering them. */
final class EmailMessageSize
{
    private const int ATTACHMENT_BUDGET_BYTES = 8_000_000;

    // The SES SDK keeps the MIME message, its base64 copy and the request body in memory.
    // Allow room for those buffers and the SDK's temporary copies during serialization.
    private const int SES_MEMORY_FACTOR = 8;

    // Reserve room for the body and headers during selection. The final MIME check is authoritative.
    private int $remaining = self::ATTACHMENT_BUDGET_BYTES - 64_000;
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
        // Once all removable parts are links, the body may still fit the transport.
        if ($this->hasAttachments && $this->bytes > self::ATTACHMENT_BUDGET_BYTES) {
            $this->exceededLimit = 'budget';
            throw new \LengthException('The encoded notification exceeds the attachment budget.');
        }

        if (EmailTransportSizeLimit::exceededBy($transport, $this->bytes)) {
            $this->exceededLimit = 'transport';
            throw new \LengthException('The encoded notification exceeds the SES message size limit.');
        }

        if (in_array($transport, ['ses', 'ses-v2'], true) && !MemoryLimit::allows($this->bytes * self::SES_MEMORY_FACTOR)) {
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
}
