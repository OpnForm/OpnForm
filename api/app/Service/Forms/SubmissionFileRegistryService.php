<?php

namespace App\Service\Forms;

use App\Models\Forms\FormSubmission;
use App\Models\Forms\FormSubmissionFile;

class SubmissionFileRegistryService
{
    public function __construct(private SubmissionFilePathService $filePathService)
    {
    }

    public function track(FormSubmission $submission, array $data): void
    {
        $this->trackPaths($submission, $this->filePathService->fromData($submission->form, $data));
    }

    public function inheritDraftFiles(FormSubmission $submission, FormSubmission $draft): void
    {
        $paths = $draft->storedFiles()->pluck('path')
            ->concat($this->filePathService->fromData($submission->form, $draft->data ?? []))
            ->unique();
        $this->trackPaths($submission, $paths->all());
    }

    private function trackPaths(FormSubmission $submission, array $paths): void
    {
        $now = now();
        $rows = collect($paths)
            ->map(fn (string $path) => [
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
