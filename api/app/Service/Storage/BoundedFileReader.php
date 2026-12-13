<?php

namespace App\Service\Storage;

use App\Support\MemoryLimit;
use Illuminate\Support\Facades\Storage;

final class BoundedFileReader
{
    /** Read only the expected bytes, leaving room for adapter buffers and rendering. */
    public static function read(string $path, int $size): ?string
    {
        if ($size <= 0 || !MemoryLimit::allows($size * 2 + 8 * 1024 * 1024)) {
            return null;
        }
        $stream = Storage::readStream($path);
        if (!is_resource($stream)) {
            return null;
        }
        try {
            $contents = stream_get_contents($stream, $size + 1);
            return is_string($contents) && strlen($contents) === $size ? $contents : null;
        } finally {
            fclose($stream);
        }
    }
}
