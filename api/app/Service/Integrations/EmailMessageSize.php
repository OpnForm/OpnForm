<?php

namespace App\Service\Integrations;

use App\Support\MemoryLimit;
use Symfony\Component\Mime\Email;

/** One recipient and attempt. Laravel shallow-clones notifications before rendering them. */
final class EmailMessageSize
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
    public ?int $bytes = null;
    public ?string $exceededLimit = null;
    public bool $hasAttachments = false;
    public bool $hasPdfsAndPreviews = false;
    public int $linkedImages = 0;
    public int $unavailableImages = 0;
    public int $linkedPdfs = 0;
    public int $unavailablePdfs = 0;

    public function __construct(public readonly ?array $previewFallback = null)
    {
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
        // Base64 attachments keep the encoded, wrapped and trimmed copies.
        $encodingMemory = 0;
        foreach ([$message->getTextBody(), $message->getHtmlBody()] as $body) {
            if (is_string($body)) {
                $encodingMemory = max($encodingMemory, self::quotedPrintableMemory($body));
            }
        }
        foreach ($attachments as $part) {
            $encodingMemory = max($encodingMemory, strlen($part->getBody()) * 5);
        }
        $this->requireMemory($encodingMemory + self::MEMORY_OVERHEAD_BYTES);

        $this->bytes = 0;
        foreach ($message->toIterable() as $chunk) {
            $this->bytes += strlen($chunk);
        }
        unset($chunk);

        // Once all removable parts are links, the body may still fit the transport.
        if ($this->hasAttachments && $this->bytes > self::ATTACHMENT_BUDGET_BYTES) {
            $this->exceededLimit = 'budget';
            throw new \LengthException('The encoded notification exceeds the attachment budget.');
        }

        if (EmailTransportSizeLimit::exceededBy($transport, $this->bytes)) {
            $this->exceededLimit = 'transport';
            throw new \LengthException('The encoded notification exceeds the SES message size limit.');
        }

        if (in_array($transport, ['ses', 'ses-v2'], true)) {
            $this->requireMemory($this->bytes * self::SES_MEMORY_FACTOR + self::MEMORY_OVERHEAD_BYTES);
        }
    }

    private function requireMemory(int $bytes): void
    {
        if (MemoryLimit::allows($bytes)) {
            return;
        }

        // A previous attempt or recipient can leave large rendered views in cycles.
        gc_collect_cycles();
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
