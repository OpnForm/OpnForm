<?php

namespace App\Jobs\Form;

use App\Integrations\Google\Google;
use App\Models\Integration\FormIntegrationsEvent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Throwable;

class WriteGoogleSheetsSubmissionTimestamp implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public const WARNING = 'The submission was synced, but Google Sheets could not store its submission time as a cell note.';

    public int $tries = 1;
    public int $timeout = 10;
    public bool $failOnTimeout = true;

    public function __construct(
        private int $eventId,
        private string $spreadsheetId,
        private string $oauthId,
        private string $range,
        private array $answers,
        private string $timestamp,
        private int $expiresAt,
    ) {
    }

    public function schedule(FormIntegrationsEvent $event): void
    {
        $dispatch = function () use ($event) {
            try {
                Bus::dispatch($this);
            } catch (Throwable $exception) {
                // A failed note dispatch must never turn a delivered answer into a retryable failure.
                Log::warning('Could not dispatch a Sheets timestamp note', [
                    'integration_event_id' => $event->id,
                    'exception_type' => $exception::class,
                ]);
                self::recordWarning($event);
            }
        };

        if (config('queue.connections.' . config('queue.default') . '.driver') === 'sync') {
            defer($dispatch)->always();
        } else {
            $dispatch();
        }
    }

    public function handle(): void
    {
        $event = FormIntegrationsEvent::find($this->eventId);
        if (!$event || $event->status !== FormIntegrationsEvent::STATUS_SUCCESS) {
            return;
        }

        $integration = $event->integration;
        // A longer delay increases the chance that the append range has been reused.
        if (now()->getTimestamp() >= $this->expiresAt
            || !$integration
            || (string) $integration->oauth_id !== $this->oauthId
            || ($integration->data->spreadsheet_id ?? null) !== $this->spreadsheetId
            || !app(Google::class, ['formIntegration' => $integration])->sheets()->writeTimestampNote(
                $this->spreadsheetId,
                $this->range,
                $this->answers,
                $this->timestamp,
            )) {
            self::recordWarning($event);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $event = FormIntegrationsEvent::find($this->eventId);
        if ($event) {
            self::recordWarning($event);
        }
    }

    private static function recordWarning(FormIntegrationsEvent $event): void
    {
        try {
            $event->update(['data' => [...(array) $event->data, 'warning' => self::WARNING]]);
        } catch (Throwable $exception) {
            Log::warning('Could not record a Sheets timestamp note warning', [
                'integration_event_id' => $event->id,
                'exception_type' => $exception::class,
            ]);
        }
    }
}
