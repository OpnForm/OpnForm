<?php

namespace App\Integrations\Handlers;

use App\Models\Integration\FormIntegration;
use App\Events\Forms\FormSubmitted;
use App\Models\Forms\Form;
use App\Models\Integration\FormIntegrationsEvent;
use App\Service\Forms\FormSubmissionFormatter;
use App\Service\Forms\FormLogicConditionChecker;
use App\Service\Forms\SubmissionUrlService;
use App\Service\Formulas\ComputedVariableEvaluator;
use App\Service\Integrations\RecordWebhookOutcome;
use App\Service\Security\PublicWebhookUrl;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

abstract class AbstractIntegrationHandler
{
    protected $form = null;
    protected $submissionData = null;
    protected array $submissionMeta = [];
    protected $integrationData = null;
    protected $provider = null;
    protected ?array $computedValues = null;

    public function __construct(
        protected FormSubmitted $event,
        protected FormIntegration $formIntegration,
        protected array $integration
    ) {
        $this->form = $event->form;
        $this->submissionData = $event->data;
        $this->submissionMeta = $event->meta;
        $this->integrationData = $formIntegration->data;
        $this->provider = $formIntegration->provider;
    }

    /**
     * Get computed variable values for this submission
     */
    protected function getComputedValues(): array
    {
        if ($this->computedValues === null) {
            $this->computedValues = ComputedVariableEvaluator::evaluateForSubmission(
                $this->form,
                $this->submissionData
            );
        }
        return $this->computedValues;
    }

    protected function getProviderName(): string
    {
        return $this->integration['name'] ?? '';
    }

    protected function logicConditionsMet(): bool
    {
        $logic = $this->formIntegration->getAttribute('logic');
        if (!$logic || empty((array) $logic)) {
            return true;
        }
        return FormLogicConditionChecker::conditionsMetWithForm(
            json_decode(json_encode($logic), true),
            $this->submissionData,
            $this->form,
            // Decided as when the submission was made, not when the queue or a retry gets to it
            $this->event->submissionTime()
        );
    }

    protected function shouldRun(): bool
    {
        return $this->logicConditionsMet();
    }

    protected function skipReason(): string
    {
        return 'Integration conditions were not met. No request was sent.';
    }

    protected function getWebhookUrl(): ?string
    {
        return '';
    }

    /**
     * Default webhook payload. Can be changed in child classes.
     */
    protected function getWebhookData(): array
    {
        return self::formatWebhookData($this->form, $this->submissionData, $this->submissionMeta);
    }

    public function run(?FormIntegrationsEvent $attempt = null): FormIntegrationsEvent
    {
        $eventMetadata = $this->getEventMetadata();

        if ($this->formIntegration->pausesOnRepeatedFailures()) {
            $current = $this->formIntegration->fresh();
            if ($current?->status !== FormIntegration::STATUS_ACTIVE
                || ($current->failure_streak['version'] ?? null) !== ($this->formIntegration->failure_streak['version'] ?? null)
                || (!$attempt && $this->predatesReactivation($current))) {
                return $this->recordEvent([
                    'status' => 'skipped',
                    'data' => array_merge($eventMetadata, ['message' => 'The integration was disabled, changed, or reactivated before delivery.']),
                ], $attempt);
            }
        }

        try {
            if (!$this->shouldRun()) {
                $attributes = ['status' => 'skipped', 'data' => ['message' => $this->skipReason()]];
            } else {
                $response = $this->handle();
                $attributes = $response instanceof Response
                    ? $this->httpOutcome($response)
                    : ['status' => FormIntegrationsEvent::STATUS_SUCCESS, 'data' => []];
            }
        } catch (\Exception $e) {
            $attributes = [
                'status' => FormIntegrationsEvent::STATUS_ERROR,
                'data' => $this->extractEventDataFromException($e),
            ];
        }

        $attributes['data'] = array_merge($eventMetadata, $attributes['data']);
        if ($attributes['status'] === FormIntegrationsEvent::STATUS_ERROR) {
            Log::error('Integration failed', array_merge([
                'form_id' => $this->form->id,
                'integration_id' => $this->formIntegration->id,
            ], $attributes['data']));
        }

        try {
            return $this->recordEvent($attributes, $attempt);
        } catch (\Exception $exception) {
            if ($attempt) {
                // Keep the durable retry reservation and never classify storage errors as delivery failures.
                throw $exception;
            }

            Log::error('Could not record integration outcome', [
                'form_id' => $this->form->id,
                'integration_id' => $this->formIntegration->id,
                'exception_type' => get_class($exception),
            ]);

            // A recoverable history write failure must not prevent the other integrations from running.
            return $this->recordEvent([
                'status' => 'unknown',
                'data' => array_merge($attributes['data'], [
                    'message' => FormIntegrationsEvent::UNKNOWN_OUTCOME,
                ]),
            ]);
        }
    }

    private function predatesReactivation(FormIntegration $integration): bool
    {
        $resumeAfter = $integration->failure_streak['resume_after'] ?? null;
        if ($resumeAfter === null) {
            return false;
        }

        // Legacy queued events were created before automatic deactivation existed.
        return $this->event->submittedAt === null || $this->event->submittedAt <= $resumeAfter;
    }

    protected function recordEvent(array $attributes, ?FormIntegrationsEvent $attempt = null): FormIntegrationsEvent
    {
        if ($this->formIntegration->pausesOnRepeatedFailures() || $this->formIntegration->integration_id === 'telegram') {
            return app(RecordWebhookOutcome::class)->handle($this->formIntegration, $attributes, $attempt);
        }

        if (!$attempt) {
            return $this->formIntegration->events()->create($attributes);
        }

        $attributes['data'] = array_merge((array) $attempt->data, $attributes['data'] ?? []);
        $attempt->update($attributes);
        if ($attempt->status === FormIntegrationsEvent::STATUS_ERROR) {
            \App\Events\Models\FormIntegrationsEventCreated::dispatch($attempt);
        }

        return $attempt;
    }

    public function created(): void
    {
        //
    }

    /**
     * Handlers that track the HTTP outcome return the response for classification.
     */
    public function handle(): ?Response
    {
        if (!$this->shouldRun()) {
            return null;
        }

        $url = $this->getWebhookUrl();

        Http::throw()
            ->withOptions(PublicWebhookUrl::requestOptions($url))
            ->post($url, $this->getWebhookData());

        return null;
    }

    protected function sendJsonWebhook(PendingRequest $request): Response
    {
        $url = $this->getWebhookUrl();
        $payload = json_encode($this->getWebhookData(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $secret = $this->integrationData->webhook_secret ?? null;

        if ($secret !== null && !is_string($secret)) {
            throw new \InvalidArgumentException('Invalid webhook signing secret.');
        }
        if ($secret !== null && $secret !== '') {
            $request->withHeaders(['X-Webhook-Signature' => 'sha256=' . hash_hmac('sha256', $payload, $secret)]);
        }

        return $request->withOptions(PublicWebhookUrl::requestOptions($url))
            ->withBody($payload, 'application/json')
            ->post($url);
    }

    protected function httpOutcome(Response $response): array
    {
        $data = ['status' => $response->status()];
        if (!$response->successful()) {
            $data['message'] = FormIntegrationsEvent::HTTP_FAILURE;

            return ['status' => FormIntegrationsEvent::STATUS_ERROR, 'data' => $data];
        }

        return ['status' => FormIntegrationsEvent::STATUS_SUCCESS, 'data' => $data];
    }

    abstract public static function getValidationRules(?Form $form): array;

    public static function isOAuthRequired(): bool
    {
        return false;
    }

    public static function getValidationAttributes(): array
    {
        return [];
    }

    public static function formatWebhookData(Form $form, array $submissionData, array $submissionMeta = []): array
    {
        $formatter = (new FormSubmissionFormatter($form, $submissionData))
            ->useSignedUrlForFiles()
            ->showHiddenFields();

        // Old format - kept for retro-compatibility
        $oldFormatData = [];
        $formattedData = [];
        $fieldsWithValue = $formatter->getFieldsWithValue();

        foreach ($fieldsWithValue as $field) {
            $oldFormatData[$field['name']] = $field['value'];
            // New format using ID
            $formattedData[$field['id']] = [
                'value' => $field['value'],
                'name' => $field['name'],
                'type' => $field['type']
            ];
        }

        $data = [
            'form_id' => $form->id,
            'form_title' => $form->title,
            'form_slug' => $form->slug,
            'submission' => $oldFormatData,
            'data' => $formattedData,
            'message' => 'Please do not use the `submission` field. It is deprecated and will be removed in the future.'
        ];
        if (isset($submissionData['submission_id'])) {
            $data['submission_id'] = $submissionData['submission_id'];
        }
        if ($form->workspace?->hasFeature('editable_submissions') && $form->editable_submissions && isset($submissionData['submission_id'])) {
            $data['edit_link'] = SubmissionUrlService::buildEditUrl($form, $submissionData['submission_id']);
        }

        $attribution = $submissionMeta['attribution'] ?? null;
        if (is_array($attribution) && !empty($attribution)) {
            $data['meta'] = ['attribution' => $attribution];
        }

        return $data;
    }

    protected function getEventMetadata(): array
    {
        if (!isset($this->submissionData['submission_id'])) {
            return [];
        }

        return [
            'submission_id' => $this->submissionData['submission_id'],
        ];
    }

    public function extractEventDataFromException(\Exception $e): array
    {
        $sanitize = $this->formIntegration->usesSanitizedHttpDiagnostics();
        if ($e instanceof RequestException) {
            if (!$sanitize) {
                return [
                    'message' => $e->getMessage(),
                    'response' => $e->response->json(),
                    'status' => $e->response->status(),
                ];
            }

            return [
                'message' => FormIntegrationsEvent::HTTP_FAILURE,
                'status' => $e->response->status(),
            ];
        }
        if (!$sanitize) {
            return ['message' => $e->getMessage()];
        }

        return [
            'message' => $e instanceof ConnectionException
                ? FormIntegrationsEvent::CONNECTION_FAILURE
                : FormIntegrationsEvent::UNCONFIRMED_FAILURE,
        ];
    }

    /**
     * Used in FormIntegrationRequest to format integration
     */
    public static function formatData(array $data): array
    {
        return $data;
    }
}
