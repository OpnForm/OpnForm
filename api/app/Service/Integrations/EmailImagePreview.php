<?php

namespace App\Service\Integrations;

use GdImage;

final class EmailImagePreview
{
    public const MAX_SOURCE_BYTES = 16 * 1024 * 1024;
    private const MAX_PIXELS = 25_000_000;
    private const MAX_EDGE = 1200;
    private const MAX_BYTES = 300_000;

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
        $limit = ini_parse_quantity(ini_get('memory_limit'));
        if ($limit > 0 && memory_get_usage(true) + $pixels * 5 + 24 * 1024 * 1024 > $limit) {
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
