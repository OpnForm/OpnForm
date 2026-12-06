<?php

namespace App\Listeners\Forms;

use App\Events\Models\FormSubmissionDeleted;
use App\Events\Models\FormSubmissionSaved;
use App\Jobs\Form\SendSubmissionWebhookJob;
use App\Models\Forms\FormSubmission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tells the instance's submission webhook, if one is set, that a submission of any form was
 * completed, updated or deleted.
 */
class SendSubmissionWebhook
{
    public function handle(FormSubmissionSaved|FormSubmissionDeleted $event): void
    {
        if (!config('opnform.webhooks.submissions.url')) {
            return;
        }

        $submission = $event->submission;
        $type = $this->eventType($event, $submission);
        if ($type === null) {
            return;
        }

        $form = $submission->form;
        $payload = [
            'id' => (string) Str::uuid(),
            'event' => $type,
            'occurred_at' => now()->toIso8601ZuluString('microsecond'),
            'workspace_id' => $form?->workspace_id,
            'form_id' => $submission->form_id,
            'form_slug' => $form?->slug,
            'submission_id' => $submission->id,
        ];

        // Not before the submission's transaction commits, or the receiver could fetch the old state.
        DB::afterCommit(function () use ($payload) {
            try {
                SendSubmissionWebhookJob::dispatch($payload);
            } catch (Throwable $exception) {
                // With the sync queue the request is sent here: a failed send must not fail the submission.
                report($exception);
            }
        });
    }

    /**
     * Partial submissions are never announced. The status before the save tells a finished partial
     * submission from an edit; a version restore saves a model without one, so it counts as an edit.
     */
    private function eventType(FormSubmissionSaved|FormSubmissionDeleted $event, FormSubmission $submission): ?string
    {
        $status = $submission->status;
        $before = $submission->getOriginal('status');
        // wasRecentlyCreated stays true for later saves of the same instance; only this save has no original.
        $created = $submission->wasRecentlyCreated && $before === null;

        return match (true) {
            $event instanceof FormSubmissionDeleted => $status === FormSubmission::STATUS_PARTIAL ? null : SendSubmissionWebhookJob::EVENT_DELETED,
            $created => $status === FormSubmission::STATUS_COMPLETED ? SendSubmissionWebhookJob::EVENT_COMPLETED : null,
            $status === FormSubmission::STATUS_COMPLETED && $before === FormSubmission::STATUS_PARTIAL => SendSubmissionWebhookJob::EVENT_COMPLETED,
            $status === FormSubmission::STATUS_PARTIAL && $before === FormSubmission::STATUS_PARTIAL => null,
            // An edit, or a version restore, which can also take a completed submission back to partial.
            default => SendSubmissionWebhookJob::EVENT_UPDATED,
        };
    }
}
