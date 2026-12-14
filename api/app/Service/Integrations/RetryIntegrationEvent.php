<?php

namespace App\Service\Integrations;

use App\Events\Forms\FormSubmitted;
use App\Listeners\Forms\NotifyFormSubmission;
use App\Models\Forms\FormSubmission;
use App\Models\Integration\FormIntegration;
use App\Models\Integration\FormIntegrationsEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RetryIntegrationEvent
{
    public function handle(FormIntegration $integration, int $eventId): FormIntegrationsEvent
    {
        // Reserve a durable attempt under a short lock, before any external send.
        [$handler, $attempt] = DB::transaction(function () use ($integration, $eventId): array {
            $integration = FormIntegration::whereKey($integration->id)->lockForUpdate()->firstOrFail();
            $event = $integration->events()->findOrFail($eventId);
            $event->setRelation('integration', $integration);

            if ($reason = $event->retryUnavailableReason()) {
                throw ValidationException::withMessages(['event' => [$reason]]);
            }

            $submission = $integration->form->submissions()->whereKey($event->getSubmissionId())
                ->where('status', FormSubmission::STATUS_COMPLETED)->lockForUpdate()->first();
            if (!$submission) {
                throw ValidationException::withMessages(['event' => ['The completed submission is no longer available.']]);
            }

            $answers = $submission->data ?? [];
            if ($integration->integration_id === 'email' && isset($submission->meta['matched_submission_fields'])) {
                $answers = array_intersect_key($answers, array_flip($submission->meta['matched_submission_fields']));
            }
            $formSubmitted = new FormSubmitted(
                $integration->form,
                array_replace($answers, ['submission_id' => $submission->id]),
                $submission->meta ?? []
            );
            if ($integration->integration_id === 'google_sheets') {
                $formSubmitted->isResubmission = true;
                $formSubmitted->completedAt = $submission->submitted_at?->toIso8601ZuluString()
                    ?? data_get($event->data, 'submitted_at');
            }

            $handler = NotifyFormSubmission::getIntegrationHandler($formSubmitted, $integration);
            $attempt = $integration->events()->createQuietly([
                'status' => 'processing',
                'data' => ['submission_id' => $submission->id, 'retry_of' => $event->id],
            ]);
            $attempt->setRelation('integration', $integration);

            return [$handler, $attempt];
        });

        // A crash or persistence failure leaves the committed attempt visible and blocks replay.
        return $handler->run($attempt);
    }
}
