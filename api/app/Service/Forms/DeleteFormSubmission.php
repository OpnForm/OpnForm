<?php

namespace App\Service\Forms;

use App\Models\Forms\Form;
use App\Models\Forms\FormSubmission;
use App\Models\Forms\FormSubmissionFile;
use App\Models\Version;
use Carbon\CarbonInterface;
use Generator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Throwable;

readonly class DeleteFormSubmission
{
    public function __construct(private FormSummaryService $summaryService)
    {
    }

    public function execute(
        Form $form,
        int $submissionId,
        ?CarbonInterface $updatedBefore = null,
        bool $invalidateCaches = true
    ): bool {
        $deleted = $this->deleteBatch($form, [$submissionId], $updatedBefore) > 0;

        if ($deleted && $invalidateCaches) {
            $this->invalidateCachesSafely($form);
        }

        return $deleted;
    }

    public function executeMany(
        Form $form,
        iterable $submissionIds,
        ?CarbonInterface $updatedBefore = null
    ): int {
        $deleted = 0;

        try {
            $ids = LazyCollection::make(fn (): Generator => yield from $submissionIds);
            foreach ($ids->values()->chunk(100) as $batch) {
                $deleted += $this->deleteBatch($form, $batch->all(), $updatedBefore);
            }
        } finally {
            if ($deleted > 0) {
                $this->invalidateCachesSafely($form);
            }
        }

        return $deleted;
    }

    private function deleteBatch(Form $form, array $ids, ?CarbonInterface $updatedBefore): int
    {
        return DB::transaction(function () use ($form, $ids, $updatedBefore): int {
            $query = $form->submissions()->whereKey($ids);
            if ($updatedBefore) {
                $query->where('updated_at', '<=', $updatedBefore);
            }

            $submissions = $query->orderBy('id')->lockForUpdate()->get();
            if ($submissions->isEmpty()) {
                return 0;
            }

            $submissions->load('storedFiles');
            // versionable_id is a string even when the submission key is an integer.
            $versions = Version::query()
                ->where('versionable_type', FormSubmission::class)
                ->whereIn('versionable_id', array_map('strval', $submissions->modelKeys()));
            $history = $form->submissionFileFieldIds() !== []
                ? (clone $versions)->get()->groupBy('versionable_id')
                : null;

            foreach ($submissions as $submission) {
                $submission->setRelation('form', $form);
                if ($history !== null) {
                    $submission->setRelation('versions', $history->get($submission->id, new Collection()));
                }
            }

            FormSubmission::deleteLockedBatch($form, $submissions);
            FormSubmissionFile::whereIn('form_submission_id', $submissions->modelKeys())->delete();
            $versions->delete();

            return $submissions->count();
        });
    }

    private function invalidateCachesSafely(Form $form): void
    {
        try {
            $form->forget('submissions_count');
            $form->workspace?->forget('submissions_count');
            $this->summaryService->clearFormSummaryCache($form);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
