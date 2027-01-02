<?php

namespace App\Service\Integrations\Email;

use Symfony\Component\Mime\Email;

final class MessageSize
{
    public const int PREVIEW_BUDGET = 8_000_000;

    public static function encodedBytes(int $bytes): int
    {
        // Each 57 bytes produces 76 base64 characters followed by CRLF.
        return intdiv($bytes + 56, 57) * 78;
    }

    public static function fitsWithPreviews(Email $message): bool
    {
        $size = self::measure($message, self::PREVIEW_BUDGET);
        return $size <= self::PREVIEW_BUDGET && self::canEncode($size, withPreviews: true);
    }

    /** Check the required attachments before any optional previews are added. */
    public static function checkSesAttachments(Email $message, int $pdfBytes): void
    {
        // SES v1 only. SMTP and SES v2 have different quotas.
        // https://docs.aws.amazon.com/ses/latest/dg/quotas.html
        $limit = 10 * 1024 * 1024;
        // Symfony encodes each in-memory attachment in one chunk, even in toIterable().
        $size = self::encodedBytes($pdfBytes);
        if ($size <= $limit && self::canEncode($size)) {
            $size = self::measure($message, $limit);
        }
        if ($size > $limit) {
            throw new EmailSizeException('MessageTooLarge', 'The email with its attached PDFs exceeds the SES size limit. Reduce the attachment size.');
        }
        if (!self::canEncode($size)) {
            throw new EmailSizeException('EmailMemoryLimit', 'The server has too little memory to send the attached PDFs through SES.');
        }
    }

    private static function measure(Email $message, int $limit): int
    {
        $bytes = 0;
        foreach ($message->toIterable() as $chunk) {
            $bytes += strlen($chunk);
            if ($bytes > $limit) {
                break;
            }
        }

        return $bytes;
    }

    private static function canEncode(int $bytes, bool $withPreviews = false): bool
    {
        // SES v1 keeps the MIME body, its base64 data and a URL encoding buffer (3x base64).
        // Even a small buffer can require its own 2 MiB PHP allocation.
        $block = 2 * 1024 * 1024;
        $base64 = 4 * intdiv($bytes + 2, 3);
        $buffers = max($block, $bytes) + max($block, $base64) + max($block, 3 * $base64);
        // Keep room for loading the SDK and the extra inline parts.
        return self::fitsInMemory($buffers + $block + 512 * 1024 + ($withPreviews ? $block : 0));
    }

    /**
     * The same allocation can fit after the worker releases a previous message.
     *
     * @phpstan-impure
     */
    public static function fitsInMemory(int|float $bytes): bool
    {
        $limit = ini_parse_quantity(ini_get('memory_limit'));

        if ($limit <= 0 || memory_get_usage(true) + $bytes <= $limit) {
            return true;
        }

        // A long-lived worker can still hold views from a previous notification.
        // Only pay for collection when the next allocation would otherwise fail.
        gc_collect_cycles();
        gc_mem_caches();

        return memory_get_usage(true) + $bytes <= $limit;
    }
}
