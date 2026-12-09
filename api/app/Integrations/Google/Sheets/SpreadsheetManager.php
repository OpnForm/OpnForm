<?php

namespace App\Integrations\Google\Sheets;

use App\Integrations\Data\SpreadsheetData;
use App\Integrations\Google\Google;
use App\Models\Forms\Form;
use App\Models\Integration\FormIntegration;
use App\Service\Forms\FormSubmissionFormatter;
use Google\Service\Sheets;
use Google\Service\Sheets\AppendValuesResponse;
use Google\Service\Sheets\BatchUpdateSpreadsheetRequest;
use Google\Service\Sheets\BatchUpdateValuesRequest;
use Google\Service\Sheets\Spreadsheet;
use Google\Service\Sheets\ValueRange;
use GuzzleHttp\Client as HttpClient;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class SpreadsheetManager
{
    protected Sheets $driver;
    protected SpreadsheetData $data;
    private bool $timestampSkipped = false;

    public function __construct(
        protected Google $google,
        protected FormIntegration $integration
    ) {
        $this->driver = new Sheets($google->getClient());

        $this->data = empty($this->integration->data)
            ? new SpreadsheetData()
            : new SpreadsheetData(
                url: $this->integration->data->url,
                spreadsheet_id: $this->integration->data->spreadsheet_id,
                columns: array_map(
                    fn ($column) => (array)$column,
                    $this->integration->data->columns
                )
            );
    }

    public function get(string $id): Spreadsheet
    {
        $spreadsheet = $this->driver
            ->spreadsheets
            ->get($id);

        return $spreadsheet;
    }

    public function create(Form $form): Spreadsheet
    {
        $body = new Spreadsheet([
            'properties' => [
                'title' => $form->title
            ]
        ]);

        $spreadsheet = $this->driver->spreadsheets->create($body);

        $this->data->url = $spreadsheet->spreadsheetUrl;
        $this->data->spreadsheet_id = $spreadsheet->spreadsheetId;
        $this->data->columns = [];

        $this->updateHeaders($spreadsheet->spreadsheetId);

        return $spreadsheet;
    }

    public function buildColumns(): array
    {
        collect($this->integration->form->properties)->each(function ($property) {
            // Skip custom blocks
            if (Str::of($property['type'])->startsWith('nf-')) {
                return;
            }

            $key = Arr::first(
                array_keys($this->data->columns),
                fn (int $key) => $this->data->columns[$key]['id'] === $property['id']
            );

            $column = Arr::only($property, ['id', 'name']);

            if (!is_null($key)) {
                $this->data->columns[$key] = $column;
            } else {
                $this->data->columns[] = $column;
            }
        });

        $this->integration->update([
            'data' => $this->data,
        ]);
        return $this->data->columns;
    }

    public function updateHeaders(string $id): static
    {
        $columns = $this->buildColumns();

        $headers = array_map(
            fn ($column) => $column['name'],
            $columns
        );

        return $this->setHeaders($id, $headers);
    }

    protected function setHeaders(string $id, array $headers, ?string $range = null): static
    {
        $valueRange = new ValueRange([
            'values' => [$headers],
        ]);

        $valueRange->setRange(
            $range ?? $this->buildRange($headers)
        );

        $body = new BatchUpdateValuesRequest([
            'valueInputOption' => 'RAW',
            'data' => [$valueRange]
        ]);

        $this->driver
            ->spreadsheets_values
            ->batchUpdate($id, $body);

        return $this;
    }

    public function buildRow(array $submissionData): array
    {
        $formatter = (new FormSubmissionFormatter($this->integration->form, $submissionData))->useSignedUrlForFiles()->showHiddenFields()->outputStringsOnly();

        $fields = $formatter->getFieldsWithValue();

        return collect($this->data->columns)
            ->map(function (array $column) use ($fields) {
                $field = Arr::first($fields, fn ($field) => $field['id'] === $column['id']);

                return $field ? $field['value'] : '';
            })
            ->toArray();
    }

    public function submit(array $submissionData, ?string $submittedAt = null): static
    {
        $id = $this->data->spreadsheet_id;
        $headers = array_column($this->buildColumns(), 'name');
        $range = $this->buildRange($headers);
        $current = $submittedAt !== null ? $this->readHeaders($id, $range) : null;
        $range = $current?->getRange() ?: $range;
        if (($current?->getValues()[0] ?? null) !== $headers) {
            $this->setHeaders($id, $headers, $range);
        }

        $row = $this->buildRow($submissionData);
        $append = $this->addRow($id, $row, $range);

        $this->timestampSkipped = $submittedAt !== null
            && ($current === null || !$this->writeTimestampNote($id, $append, $row, $submittedAt));

        return $this;
    }

    private function readHeaders(string $id, string $range): ?ValueRange
    {
        try {
            return $this->optionalDriver()->spreadsheets_values->get($id, $range, ['valueRenderOption' => 'FORMULA']);
        } catch (Throwable) {
            // Preserve the usual header write and answer append if the optional read is unavailable.
            return null;
        }
    }

    private function optionalDriver(): Sheets
    {
        $client = clone $this->driver->getClient();
        $client->setHttpClient(new HttpClient([
            'connect_timeout' => 3,
            'timeout' => 10,
        ] + $client->getHttpClient()->getConfig()));

        return new Sheets($client);
    }

    public function timestampWasSkipped(): bool
    {
        return $this->timestampSkipped;
    }

    private function writeTimestampNote(string $id, AppendValuesResponse $append, array $answers, string $timestamp): bool
    {
        $range = $append->getUpdates()?->getUpdatedRange();
        if (!$range || !array_filter($answers, fn ($answer) => $answer !== '')) {
            return false;
        }

        try {
            $driver = $this->optionalDriver();
            $spreadsheet = $driver->spreadsheets->get($id, [
                'ranges' => [$range],
                'fields' => 'sheets(properties(sheetId),data(startRow,startColumn,rowData(values(userEnteredValue,note))))',
            ]);
            $sheet = $spreadsheet->getSheets()[0] ?? null;
            $data = $sheet?->getData()[0] ?? null;
            $cells = $data?->getRowData()[0]?->getValues() ?? [];
            $sheetId = $sheet?->getProperties()?->getSheetId();
            if ($sheetId === null || $data === null) {
                return false;
            }

            foreach ($answers as $index => $answer) {
                $value = ($cells[$index] ?? null)?->getUserEnteredValue();
                $liveValue = $value?->getStringValue() ?? $value?->getNumberValue() ?? $value?->getBoolValue() ?? '';
                $matches = is_int($answer) || is_float($answer)
                    ? (is_int($liveValue) || is_float($liveValue)) && (float) $liveValue === (float) $answer
                    : $liveValue === $answer;
                if ($value?->getFormulaValue() !== null || !$matches) {
                    // A change in Google Sheets may have moved the response after the append.
                    return false;
                }
            }

            $note = $cells[0]?->getNote() ?? '';
            $prefix = 'Submitted at (UTC): ';
            $line = $prefix . $timestamp;
            if (str_starts_with($note, $prefix)) {
                return strtok($note, "\n") === $line;
            }
            $driver->spreadsheets->batchUpdate($id, new BatchUpdateSpreadsheetRequest(['requests' => [
                ['updateCells' => [
                    'start' => [
                        'sheetId' => $sheetId,
                        'rowIndex' => $data->getStartRow() ?? 0,
                        'columnIndex' => $data->getStartColumn() ?? 0,
                    ],
                    'rows' => [['values' => [['note' => $note === '' ? $line : $line . "\n" . $note]]]],
                    'fields' => 'note',
                ]],
            ]]));

            return true;
        } catch (Throwable $exception) {
            // Google already accepted the answers. An optional timestamp failure must not replay them.
            Log::warning('Could not write an optional Sheets timestamp note', [
                'integration_id' => $this->integration->id,
                'exception_type' => $exception::class,
            ]);
            return false;
        }
    }

    public function addRow(string $id, array $values, ?string $range = null): AppendValuesResponse
    {
        $valueRange = new ValueRange([
            'values' => [$values],
        ]);

        $params = [
            'valueInputOption' => 'RAW',
        ];

        return $this->driver
            ->spreadsheets_values
            ->append(
                $id,
                $range ?? $this->buildRange($values),
                $valueRange,
                $params
            );
    }

    protected function buildRange(array $values): string
    {
        $columnsCount = count($values);
        $endColumn = $this->getColumnLetter($columnsCount);
        return "A1:{$endColumn}1";
    }


    protected function getColumnLetter(int $columnIndex): string
    {
        $columnLetter = '';
        while ($columnIndex > 0) {
            $columnIndex--;
            $columnLetter = chr(65 + ($columnIndex % 26)) . $columnLetter;
            $columnIndex = (int)($columnIndex / 26);
        }
        return $columnLetter;
    }
}
