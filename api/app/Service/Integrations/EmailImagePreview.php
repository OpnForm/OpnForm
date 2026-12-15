<?php

namespace App\Service\Integrations;

use App\Service\Storage\BoundedFileReader;
use App\Service\Storage\FileUploadPathService;
use App\Support\MemoryLimit;
use GdImage;
use Illuminate\Support\Facades\Storage;

final class EmailImagePreview
{
    private const int MAX_SOURCE_BYTES = 16 * 1024 * 1024;
    private const int MAX_PIXELS = 25_000_000;
    private const int MAX_EDGE = 1200;
    private const int MAX_BYTES = 300_000;

    // Bound storage and resizing work even when none of the previews will fit.
    // All recipients of one notification share the limits and prepared previews.
    private int $remainingAttempts = 32;
    private int $remainingSourceBytes = 64 * 1024 * 1024;
    /** @var array<string, array{contents:string, mime_type:string}|int> */
    private array $cache = [];
    /** @var array<string, true> */
    private array $missing = [];

    public function __construct(private readonly ?int $formId)
    {
    }

    public function isMissing(string $name): bool
    {
        return isset($this->missing[$name]);
    }

    /** @return array{contents: string, mime_type: string}|null */
    public function forMessage(string $name, EmailMessageSize $size): ?array
    {
        $cached = $this->cache[$name] ?? null;
        if (is_array($cached)) {
            return $size->reserve(strlen($cached['contents'])) ? $cached : null;
        }

        // Zero marks an unusable image. For previews that did not fit, keep
        // just the byte count so a recipient with more room can still try.
        if ($this->formId === null || !$size->fits($cached ?? 1) || !$this->remainingAttempts || !$this->remainingSourceBytes) {
            return null;
        }

        $this->remainingAttempts--;
        $preview = $this->load($name);
        if (!$preview) {
            $this->cache[$name] = 0;
            return null;
        }

        $bytes = strlen($preview['contents']);
        if (!$size->reserve($bytes)) {
            $this->cache[$name] = $bytes;
            return null;
        }

        return $this->cache[$name] = $preview;
    }

    private function load(string $name): ?array
    {
        $path = FileUploadPathService::getFileUploadPath($this->formId, $name);
        if (!Storage::exists($path)) {
            // Only confirmed absence rules out a link. A failed preview can still have an original.
            $this->missing[$name] = true;
            return null;
        }

        $bytes = Storage::size($path);
        if ($bytes <= 0 || $bytes > min(self::MAX_SOURCE_BYTES, $this->remainingSourceBytes)) {
            return null;
        }

        $this->remainingSourceBytes -= $bytes;
        $contents = BoundedFileReader::read($path, $bytes);
        return is_string($contents) ? self::make($contents) : null;
    }

    /** @return array{contents: string, mime_type: string}|null */
    public static function make(string $contents): ?array
    {
        if (strlen($contents) < 10 || strlen($contents) > self::MAX_SOURCE_BYTES) {
            return null;
        }

        $info = @getimagesizefromstring($contents);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF], true)) {
            return null;
        }
        [$width, $height, $type] = $info;
        $edge = max($width, $height);
        $pixels = $width * $height;
        if (!$pixels || $edge > 16_384 || $pixels > self::MAX_PIXELS) {
            return null;
        }

        if ($edge <= self::MAX_EDGE && strlen($contents) <= self::MAX_BYTES) {
            return ['contents' => $contents, 'mime_type' => $info['mime']];
        }

        // Keep small animations intact. GD would silently discard all but the first frame.
        if ($type === IMAGETYPE_GIF || !function_exists('imagecreatefromstring')
            || ($type === IMAGETYPE_JPEG && !function_exists('imagejpeg'))) {
            return null;
        }

        // Bound decoding before allocating the full bitmap, including room for the preview and encoder.
        if (!MemoryLimit::allows($pixels * 5 + 24 * 1024 * 1024)) {
            return null;
        }

        $source = @imagecreatefromstring($contents);
        if (!$source) {
            return null;
        }
        $orientation = $type === IMAGETYPE_JPEG ? self::orientation($contents) : 1;
        $scale = min(1, self::MAX_EDGE / $edge);
        // Detailed photos and transparent PNGs may need fewer pixels to fit.
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $preview = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
            imagealphablending($preview, false);
            imagesavealpha($preview, true);
            imagecopyresampled($preview, $source, 0, 0, 0, 0, imagesx($preview), imagesy($preview), $width, $height);
            $bytes = self::encode(self::orient($preview, $orientation), $type);
            if ($bytes === '') {
                return null;
            }
            if (strlen($bytes) <= self::MAX_BYTES) {
                return ['contents' => $bytes, 'mime_type' => $info['mime']];
            }
            $scale *= 0.9 * sqrt(self::MAX_BYTES / strlen($bytes));
        }

        return null;
    }

    private static function orientation(string $contents): int
    {
        if (!function_exists('exif_read_data') || !str_contains($contents, "Exif\0\0")) {
            return 1;
        }

        $stream = fopen('php://temp', 'w+b');
        try {
            fwrite($stream, $contents);
            rewind($stream);
            return (int) (@exif_read_data($stream, 'IFD0')['Orientation'] ?? 1);
        } finally {
            fclose($stream);
        }
    }

    private static function orient(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }

        return match ($orientation) {
            3 => imagerotate($image, 180, 0),
            5, 8 => imagerotate($image, 90, 0),
            6, 7 => imagerotate($image, -90, 0),
            default => $image,
        };
    }

    private static function encode(GdImage $image, int $type): string
    {
        ob_start();
        try {
            $encoded = $type === IMAGETYPE_JPEG ? imagejpeg($image, null, 82) : imagepng($image);
            return $encoded ? ob_get_contents() : '';
        } finally {
            ob_end_clean();
        }
    }
}
