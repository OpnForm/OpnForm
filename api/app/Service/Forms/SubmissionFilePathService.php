<?php

namespace App\Service\Forms;

use App\Models\Forms\Form;
use App\Service\Storage\FileUploadPathService;

class SubmissionFilePathService
{
    public function fromData(Form $form, array $data): array
    {
        $types = app(SubmissionUploadFields::class)->resolve($form, $data);

        return collect($data)
            ->filter(fn ($value, $key) => $value && in_array($types[$key] ?? null, ['files', 'signature'], true))
            ->flatMap(fn ($value) => is_array($value) ? $value : [$value])
            // A reused field ID may contain an earlier URL, not a local file.
            ->filter(fn ($fileName) => is_string($fileName))
            ->map(fn (string $fileName) => rawurldecode($fileName))
            ->filter(fn (string $fileName) => FileUploadPathService::isValidFileName($fileName))
            ->map(fn (string $fileName) => FileUploadPathService::getFileUploadPath($form->id, $fileName))
            ->unique()
            ->values()
            ->all();
    }
}
