<?php

namespace App\Service\Forms;

use App\Models\Forms\Form;
use App\Service\Storage\FileUploadPathService;
use App\Service\Storage\FilenameUrlEncoder;
use Illuminate\Support\Facades\Storage;

class SubmissionFilePathService
{
    public function fromData(Form $form, array $data): array
    {
        $fileFieldIds = collect($form->properties)
            ->concat(collect($form->removed_properties))
            ->filter(function ($property): bool {
                $type = $property['type'] ?? null;

                return in_array($type, ['files', 'signature'], true)
                    || ($type === 'url' && ($property['file_upload'] ?? false));
            })
            ->pluck('id')
            ->filter(fn ($id): bool => $id !== null && $id !== '')
            ->map(fn ($id): string => (string) $id)
            ->all();

        return collect($data)
            ->filter(fn ($value, $key): bool => $value && in_array((string) $key, $fileFieldIds, true))
            ->filter(function ($value, $key) use ($form): bool {
                // A scalar from before upload mode may be a bare domain.
                if (!is_string($value)) {
                    return true;
                }
                $urlUpload = collect($form->properties)->concat($form->removed_properties ?? [])
                    ->contains(fn ($field): bool => (string) ($field['id'] ?? '') === (string) $key
                        && ($field['type'] ?? null) === 'url' && !empty($field['file_upload']));
                if (!$urlUpload) {
                    return true;
                }

                $name = self::storedName($form, $value);
                return self::validKey($name) && Storage::exists(FileUploadPathService::getFileUploadPath($form->id, $name));
            })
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
