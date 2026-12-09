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

    protected function setHeaders(string $id, array $headers): static
    {
        $valueRange = new ValueRange([
            'values' => [$headers],
        ]);

        $valueRange->setRange(
            $this->buildRange($headers)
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

    /**
     * @return array{range: string, answers: array}|null
     */
    public function submit(array $submissionData, ?float $headerCheckDeadline = null): ?array
    {
        $id = $this->data->spreadsheet_id;
        $headers = array_column($this->buildColumns(), 'name');
        // Spend a write on the timestamp only if we can skip the usual header write.
        $headersMatch = $this->headersMatch($id, $headers, $headerCheckDeadline);
        if (!$headersMatch) {
            $this->setHeaders($id, $headers);
        }

        $row = $this->buildRow($submissionData);
        $range = $this->addRow($id, $row)->getUpdates()?->getUpdatedRange();

        return $headersMatch && $range && array_filter($row, fn ($answer) => $answer !== '')
            ? ['range' => $range, 'answers' => $row]
            : null;
    }

    private function headersMatch(string $id, array $headers, ?float $deadline): bool
    {
        $remaining = $deadline === null ? 0 : $deadline - hrtime(true) / 1e9;
        if ($remaining <= 0) {
            return false;
        }

        try {
            $range = $this->optionalDriver($remaining)->spreadsheets_values->get(
                $id,
                $this->buildRange($headers),
                ['valueRenderOption' => 'FORMULA'],
            );

            return ($range->getValues()[0] ?? null) === $headers;
        } catch (Throwable) {
            return false;
        }
    }

    private function optionalDriver(float $timeout = 3): Sheets
    {
        $client = clone $this->driver->getClient();
        $client->setHttpClient(new HttpClient([
            'connect_timeout' => min(2, $timeout),
            'timeout' => $timeout,
        ] + $client->getHttpClient()->getConfig()));

        return new Sheets($client);
    }

    public function writeTimestampNote(string $id, string $range, array $answers, string $timestamp): bool
    {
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

            // This range comes from values.append. Comparing answers detects most intervening
            // edits, but Sheets cannot distinguish identical rows moved before this read.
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

            $note = ($cells[0] ?? null)?->getNote() ?? '';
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

    private function addRow(string $id, array $values): AppendValuesResponse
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
                $this->buildRange($values),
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
