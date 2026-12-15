<?php

namespace App\Service\Forms;

use App\Models\Forms\Form;
use App\Service\Storage\FileUploadPathService;
use App\Service\Storage\FilenameUrlEncoder;
use Illuminate\Support\Facades\Storage;

class SubmissionFilePathService
{
    // Without a status, never claim a valid partial answer as a file.
    public function fromData(Form $form, array $data, bool $partial = true): array
    {
        [$types, $data] = app(SubmissionUploadFields::class)->resolveWithUploads($form, $data, $partial);
        $fileFieldIds = collect($form->properties)
            ->concat(collect($form->removed_properties))
            ->filter(fn ($field): bool => in_array($types[$field['id'] ?? ''] ?? null, ['files', 'signature'], true))
            ->pluck('id')
            ->filter(fn ($id): bool => $id !== null && $id !== '')
            ->map(fn ($id): string => (string) $id)
            ->all();

        return collect($data)
            ->filter(fn ($value, $key): bool => $value && in_array((string) $key, $fileFieldIds, true))
            ->flatMap(fn ($value): array => is_array($value) ? $value : [$value])
            ->filter(fn ($fileName): bool => is_string($fileName) && $fileName !== '')
            ->map(fn (string $fileName): string => self::storedName($form, $fileName))
            ->filter(fn (string $fileName): bool => self::validKey($fileName))
            ->map(fn (string $fileName): string => FileUploadPathService::getFileUploadPath($form->id, $fileName))
            ->unique()
            ->values()
            ->all();
    }

    public static function validKey(string $name): bool
    {
        return FileUploadPathService::isValidFileName($name) && preg_match('/\p{C}/u', $name) === 0;
    }

    public static function storedName(Form $form, string $name): string
    {
        $decoded = rawurldecode($name);
        if (!mb_check_encoding($decoded, 'UTF-8')) {
            return $name;
        }
        $decoded = FilenameUrlEncoder::isEncoded($decoded) ? FilenameUrlEncoder::decode($decoded) : $decoded;
        // Historical keys may be literal, URL-escaped, or form-encoded.
        // Prefer an existing literal key, including a literal plus sign.
        if ($decoded !== $name || str_contains($name, '+')) {
            $exists = fn (string $key): bool => self::validKey($key)
                && Storage::exists(FileUploadPathService::getFileUploadPath($form->id, $key));
            if ($exists($name)) {
                return $name;
            }
            if (str_contains($name, '+') && ($decoded === $name || !$exists($decoded))) {
                $formDecoded = urldecode($name);
                if ($exists($formDecoded)) {
                    return $formDecoded;
                }
            }
        }

        return $decoded;
    }
}
