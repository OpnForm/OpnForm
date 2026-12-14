<?php

namespace App\Service\Forms;

use App\Models\Forms\FormSubmission;
use App\Models\Forms\FormSubmissionFile;

readonly class SubmissionFileRegistryService
{
    public function __construct(private SubmissionFilePathService $filePathService)
    {
    }

    public function track(FormSubmission $submission, array $data, bool $partial = true): void
    {
        $now = now();
        $rows = collect($this->filePathService->fromData($submission->form, $data, $partial))
            ->map(fn (string $path): array => [
                'form_submission_id' => $submission->id,
                'path' => $path,
                'path_hash' => hash('sha256', $path),
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->all();

        if ($rows !== []) {
            FormSubmissionFile::query()->insertOrIgnore($rows);
        }
    }
}
