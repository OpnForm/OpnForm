<?php

namespace App\Service\Integrations\Email;

use App\Support\MemoryLimit;
use Symfony\Component\Mime\Email;

/** Shared by the Laravel notification clones for one delivery attempt only. */
final class MessageSize
{
    private const int ATTACHMENT_BUDGET_BYTES = 8_000_000;

    // The SES v1 SDK peaks around 6.34 times the MIME size when serializing
    // large messages. Round up and reserve fixed overhead even for small emails.
    private const int SES_MEMORY_FACTOR = 7;
    private const int MEMORY_OVERHEAD_BYTES = 2 * 1024 * 1024;

    // Measured with large editor images. Parsing and rendering the HTML alone
    // can hold six copies. Preparing files also needs room for temporary buffers.
    private const int RENDER_MEMORY_FACTOR = 6;
    private const int ATTACHMENT_HEADROOM_BYTES = 16 * 1024 * 1024;

    // Reserve room for the body and headers during selection. The final MIME check is authoritative.
    private int $remaining = self::ATTACHMENT_BUDGET_BYTES - 64_000;
    private ?array $earlyFallback = null;
    private bool $hasPdfsAndPreviews = false;
    public bool $hasAttachments = false;
    public ?int $bytes = null;
    public ?string $exceededLimit = null;
    public int $linkedImages = 0;
    public int $unavailableImages = 0;
    public int $linkedPdfs = 0;
    public int $unavailablePdfs = 0;

    public function __construct(private readonly ?array $previewFallback = null)
    {
    }

    public static function linksOnly(): self
    {
        $size = new self();
        $size->remaining = 0;
        return $size;
    }

    public function withoutPreviews(): ?self
    {
        // Only a local failure can be retried with PDFs before contacting the provider.
        return $this->exceededLimit && $this->hasPdfsAndPreviews && !$this->previewFallback
            ? new self($this->fallbackDetails())
            : null;
    }

    public function canRetryWithLinks(\Throwable $error): bool
    {
        return $this->hasAttachments && ($this->exceededLimit || TransportSizeLimit::isRejection($error));
    }

    public function checkTemplate(string $html): void
    {
        // The MIME check runs after both views. A pasted image can exhaust
        // the worker while parsing the template even with no attachments.
        if (stripos($html, 'data:image/') !== false) {
            $this->requireMemory(strlen($html) * self::RENDER_MEMORY_FACTOR + self::MEMORY_OVERHEAD_BYTES);
        }
    }

    public function reserveForRendering(string $html): void
    {
        if (!$this->fits()) {
            return;
        }

        // After resolving mentions, leave room for the rendered message and its encoded copy.
        $length = strlen($html);
        $renderBytes = $length * (self::RENDER_MEMORY_FACTOR + 2);
        $cause = match (true) {
            $length >= self::ATTACHMENT_BUDGET_BYTES => 'budget',
            !MemoryLimit::allows($renderBytes + self::ATTACHMENT_HEADROOM_BYTES) => 'memory',
            default => null,
        };
        if ($cause !== null) {
            $this->remaining = 0;
            $this->earlyFallback = $this->fallbackDetails($cause);
        }
    }

    public function canPreview(int $bytes): bool
    {
        return $this->previewFallback === null && $this->fits($bytes);
    }

    public function fits(int $bytes = 1): bool
    {
        return $bytes > 0 && self::encodedBytes($bytes) <= $this->remaining;
    }

    private static function encodedBytes(int $bytes): int
    {
        // Each 57-byte block becomes a 76-character base64 line plus CRLF.
        return intdiv($bytes + 56, 57) * 78;
    }

    public function reserve(int $bytes): bool
    {
        if (!$this->fits($bytes)) {
            return false;
        }

        $this->remaining -= self::encodedBytes($bytes);
        return true;
    }

    public function check(Email $message, ?string $transport = null): void
    {
        $this->bytes = null;
        $this->exceededLimit = null;
        $this->bytes = $this->measure($message);

        // Once all removable parts are links, the body may still fit the transport.
        if ($this->hasAttachments && $this->bytes > self::ATTACHMENT_BUDGET_BYTES) {
            $this->exceededLimit = 'budget';
            throw new \LengthException('The encoded notification exceeds the attachment budget.');
        }

        if (TransportSizeLimit::exceededBy($transport, $this->bytes)) {
            $this->exceededLimit = 'transport';
            throw new \LengthException('The encoded notification exceeds the SES message size limit.');
        }

        if (in_array($transport, ['ses', 'ses-v2'], true)) {
            $this->requireMemory($this->bytes * self::SES_MEMORY_FACTOR + self::MEMORY_OVERHEAD_BYTES);
        }
    }

    private function measure(Email $message): int
    {
        $attachments = $message->getAttachments();
        $this->hasAttachments = count($attachments) > 0;

        // Symfony encodes one complete part at a time even with toIterable().
        // Base64 attachments keep the encoded, wrapped and trimmed copies.
        $encodingMemory = 0;
        foreach ([$message->getTextBody(), $message->getHtmlBody()] as $body) {
            if (is_string($body)) {
                $encodingMemory = max($encodingMemory, self::quotedPrintableMemory($body));
            }
        }
        $hasPdf = false;
        $hasPreview = false;
        foreach ($attachments as $part) {
            $hasPdf = $hasPdf || $part->getContentType() === 'application/pdf';
            $hasPreview = $hasPreview || $part->getDisposition() === 'inline';
            $encodingMemory = max($encodingMemory, strlen($part->getBody()) * 5);
        }
        $this->hasPdfsAndPreviews = $hasPdf && $hasPreview;
        $this->requireMemory($encodingMemory + self::MEMORY_OVERHEAD_BYTES);

        $bytes = 0;
        foreach ($message->toIterable() as $chunk) {
            $bytes += strlen($chunk);
        }
        return $bytes;
    }

    private function requireMemory(int $bytes): void
    {
        if (!MemoryLimit::allows($bytes)) {
            $this->exceededLimit = 'memory';
            throw new \LengthException('Insufficient memory to send this message.');
        }
    }

    private static function quotedPrintableMemory(string $body): int
    {
        // Printable ASCII (including base64 editor images) stays intact except for "=".
        // Count bytes without allocating a second copy of the body.
        $counts = count_chars($body);
        $printable = array_sum(array_slice($counts, ord(' '), 95)) - $counts[ord('=')];
        $lineBreaks = $counts[ord("\r")] + $counts[ord("\n")];
        $escaped = strlen($body) - $printable - $lineBreaks;

        // Symfony temporarily expands a lone line break to "=0D=0A" and other
        // escaped bytes to "=XX". Allow for wrapping and temporary buffers.
        $loneBreaks = $lineBreaks - 2 * substr_count($body, "\r\n");
        return 4 * (strlen($body) + 2 * $escaped + 5 * $loneBreaks);
    }

    public function fallbackDetails(?string $cause = null): array
    {
        return [
            'cause' => $cause ?? $this->exceededLimit ?? 'provider',
            'original_bytes' => $this->bytes,
            'at' => now()->toIso8601String(),
        ];
    }

    public function details(): array
    {
        return array_filter([
            'size_fallback' => $this->previewFallback ?? ($this->linkedImages || $this->linkedPdfs ? $this->earlyFallback : null),
            'mime_bytes' => $this->bytes,
            'linked_images' => $this->linkedImages,
            'unavailable_images' => $this->unavailableImages,
            'linked_pdfs' => $this->linkedPdfs,
            'unavailable_pdfs' => $this->unavailablePdfs,
        ]);
    }
}
