<?php

namespace App\Service\Forms;

use App\Models\Forms\Form;
use App\Service\Storage\FileUploadPathService;

class SubmissionFilePathService
{
    // Without a status, never claim a valid partial matrix as a file.
    public function fromData(Form $form, array $data, bool $partial = true): array
    {
        $uploads = app(SubmissionUploadFields::class);
        $types = $uploads->resolve($form, $data, $partial);

        return collect($data)
            ->filter(fn ($value, $key) => $value && in_array($types[$key] ?? null, ['files', 'signature'], true))
            ->flatMap(fn ($value) => is_array($value) ? $value : [$value])
            // A reused field ID may contain an earlier URL, not a local file.
            ->filter(fn ($fileName) => is_string($fileName))
            ->map(fn (string $fileName) => $uploads->storedName($form, $fileName))
            ->filter(fn (string $fileName) => FileUploadPathService::isValidFileName($fileName))
            ->map(fn (string $fileName) => FileUploadPathService::getFileUploadPath($form->id, $fileName))
            ->unique()
            ->values()
            ->all();
    }
}
