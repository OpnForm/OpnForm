<?php

namespace App\Service\Integrations\Email;

use App\Service\Storage\FileUploadPathService;
use Illuminate\Support\Facades\Storage;

/** Limit reads and resize each upload at most once across the submission's recipients. */
final class ImagePreviewCache
{
    private const int MAX_FILES = 32;
    private int $remainingBytes = 64 * 1024 * 1024;
    private array $previews = [];

    public function __construct(private readonly int|string|null $formId)
    {
    }

    public function get(string $name): ?ImagePreview
    {
        if (array_key_exists($name, $this->previews)) {
            return $this->previews[$name];
        }

        if (!$this->formId || count($this->previews) >= self::MAX_FILES || !$this->remainingBytes) {
            return null;
        }

        try {
            $preview = $this->load(FileUploadPathService::getFileUploadPath($this->formId, $name));
        } catch (\Throwable $e) {
            report($e);
            $preview = null;
        }

        $this->previews[$name] = $preview;
        return $preview;
    }

    private function load(string $path): ?ImagePreview
    {
        if (!Storage::exists($path)) {
            return null;
        }

        $size = Storage::size($path);
        if ($size <= 0 || $size > min(ImagePreview::MAX_SOURCE_BYTES, $this->remainingBytes)
            || !MessageSize::fitsInMemory($size * 2 + 8 * 1024 * 1024)) {
            return null;
        }

        $this->remainingBytes -= $size;
        $stream = Storage::readStream($path);
        if (!is_resource($stream)) {
            return null;
        }

        try {
            $contents = stream_get_contents($stream, $size + 1);
        } finally {
            fclose($stream);
        }

        return is_string($contents) && strlen($contents) === $size ? ImagePreview::make($contents) : null;
    }
}
