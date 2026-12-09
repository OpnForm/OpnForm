<?php

namespace App\Integrations\Handlers;

use App\Events\Forms\FormSubmitted;
use App\Integrations\Google\Google;
use App\Models\Forms\Form;
use App\Models\Integration\FormIntegration;
use App\Models\Integration\FormIntegrationsEvent;
use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class GoogleSheetsIntegration extends AbstractIntegrationHandler
{
    protected Google $client;
    private bool $timestampSkipped = false;
    private bool $legacyTimestampResolved = false;
    private ?string $legacyTimestamp = null;

    public function __construct(
        protected FormSubmitted $event,
        protected FormIntegration $formIntegration,
        protected array $integration
    ) {
        parent::__construct($event, $formIntegration, $integration);

        $this->client = app(Google::class, ['formIntegration' => $formIntegration]);
    }

    public static function getValidationRules(?Form $form): array
    {
        return [];
    }

    public static function isOAuthRequired(): bool
    {
        return true;
    }

    public static function getValidationAttributes(): array
    {
        return [
            'oauth_id' => 'Google Account',
        ];
    }

    public function handle(): void
    {
        if (!$this->shouldRun()) {
            return;
        }

        Log::debug('Creating Google Spreadsheet record', [
            'spreadsheet_id' => $this->getSpreadsheetId(),
            'form_id' => $this->form->id,
            'form_slug' => $this->form->slug,
        ]);

        $sheets = $this->client->sheets()->submit($this->submissionData, $this->submissionTimestamp());
        $this->timestampSkipped = $sheets->timestampWasSkipped();
    }

    protected function getEventMetadata(): array
    {
        return array_merge(parent::getEventMetadata(), ['submitted_at' => $this->submissionTimestamp()]);
    }

    private function submissionTimestamp(): ?string
    {
        if ($this->event->completedAt !== null || $this->event->isResubmission) {
            return $this->event->completedAt;
        }

        // Old queued events also used submittedAt for edits. An identified response can supply its real completion time.
        if ($id = $this->submissionData['submission_id'] ?? null) {
            if (!$this->legacyTimestampResolved) {
                $this->legacyTimestampResolved = true;
                try {
                    $this->legacyTimestamp = $this->form->submissions()->find($id, ['submitted_at'])?->submitted_at?->toIso8601ZuluString();
                } catch (QueryException) {
                    Log::warning('Could not look up the completion time for a legacy Sheets event', [
                        'integration_id' => $this->formIntegration->id,
                    ]);
                }
            }

            return $this->legacyTimestamp;
        }

        if ($this->event->submittedAt !== null) {
            return Carbon::createFromTimestampUTC($this->event->submittedAt)->toIso8601ZuluString();
        }

        return null;
    }

    protected function recordEvent(array $attributes, ?FormIntegrationsEvent $attempt = null): FormIntegrationsEvent
    {
        if ($this->timestampSkipped && $attributes['status'] === FormIntegrationsEvent::STATUS_SUCCESS) {
            $attributes['data']['warning'] = 'The submission was synced, but Google Sheets could not store its submission time as a cell note.';
        }

        return parent::recordEvent($attributes, $attempt);
    }

    protected function getSpreadsheetId(): string
    {
        if (!isset($this->integrationData->spreadsheet_id)) {
            throw new Exception('The spreadsheed is not instantiated');
        }

        return $this->integrationData->spreadsheet_id;
    }

    protected function shouldRun(): bool
    {
        return parent::shouldRun() && $this->formIntegration->oauth_id && $this->getSpreadsheetId();
    }
}
