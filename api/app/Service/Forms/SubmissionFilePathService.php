<?php

namespace App\Service\Forms;

use App\Models\Forms\Form;
use App\Service\Storage\FileUploadPathService;

class SubmissionFilePathService
{
    public function fromData(Form $form, array $data): array
    {
        return collect(array_intersect_key($data, $form->submissionFileFieldIds()))
            ->filter()
            ->flatMap(fn ($value): array => is_array($value) ? $value : [$value])
            ->filter(fn ($fileName): bool => is_string($fileName) && $fileName !== '')
            ->map(fn (string $fileName): string => FileUploadPathService::getFileUploadPath(
                $form->id,
                urldecode($fileName)
            ))
            ->unique()
            ->values()
            ->all();
    }
}
