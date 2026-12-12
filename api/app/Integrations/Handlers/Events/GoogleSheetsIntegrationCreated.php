<?php

namespace App\Integrations\Handlers\Events;

use App\Integrations\Google\Google;
use App\Integrations\Google\Sheets\SpreadsheetSyncException;
use App\Models\Integration\FormIntegrationsEvent;

class GoogleSheetsIntegrationCreated extends AbstractIntegrationCreated
{
    public function handle(): void
    {
        try {
            $google = app(Google::class, ['formIntegration' => $this->formIntegration]);
            $google->sheets()->create($this->formIntegration->form);
        } catch (SpreadsheetSyncException $e) {
            if (!$e->requiresReconnect()) {
                throw $e;
            }

            // Report the failure to the owner without re-queueing a workbook creation.
            $data = $e->eventData();
            if (empty($this->formIntegration->data->spreadsheet_id)) {
                $data['message'] .= ' Then recreate the Google Sheets integration.';
            }
            $this->formIntegration->events()->create([
                'status' => FormIntegrationsEvent::STATUS_ERROR,
                'data' => $data,
            ]);
        }
    }
}
