<?php

namespace App\Integrations\Google\Sheets;

use App\Integrations\Data\SpreadsheetData;
use App\Integrations\Google\Google;
use App\Models\Forms\Form;
use App\Models\Integration\FormIntegration;
use App\Service\Forms\FormSubmissionFormatter;
use Google\Service\Sheets;
use Google\Service\Sheets\BatchUpdateSpreadsheetRequest;
use Google\Service\Sheets\BatchUpdateValuesRequest;
use Google\Service\Sheets\Spreadsheet;
use Google\Service\Sheets\ValueRange;
use GuzzleHttp\Client as HttpClient;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class SpreadsheetManager
{
    private const SUBMISSION_ID = 'submission_id';
    private const SUBMITTED_AT = 'submitted_at';
    private const TIMESTAMP_HEADER = 'Submitted at (UTC)';
    private const COLUMN_METADATA = 'opnform_submission_timestamp';
    private const UNIX_EPOCH_AS_SHEETS_DATE = 25569;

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
                url: $this->integration->data->url ?? '',
                spreadsheet_id: $this->integration->data->spreadsheet_id ?? '',
                columns: array_map(
                    fn ($column) => (array)$column,
                    $this->integration->data->columns ?? []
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
            ],
            'sheets' => [['properties' => ['sheetId' => 0]]],
        ]);

        $spreadsheet = $this->driver->spreadsheets->create($body);

        $this->data->url = $spreadsheet->spreadsheetUrl;
        $this->data->spreadsheet_id = $spreadsheet->spreadsheetId;
        $this->data->columns = [
            ['kind' => self::SUBMISSION_ID, 'name' => 'Submission ID'],
            $this->timestampColumn(),
        ];

        $this->initializeTimestampColumn($this->driver, $spreadsheet->spreadsheetId, 0, 1, false);
        $this->updateHeaders($spreadsheet->spreadsheetId);

        return $spreadsheet;
    }

    public function buildColumns(): array
    {
        return DB::transaction(function () {
            $stored = FormIntegration::whereKey($this->integration->id)->lockForUpdate()->firstOrFail();
            // A concurrent submission may have already reserved the timestamp column.
            if (($stored->data->spreadsheet_id ?? null) === $this->data->spreadsheet_id) {
                $this->data->columns = array_map(fn ($column) => (array) $column, $stored->data->columns ?? []);
            }

            foreach ($this->integration->form->properties as $property) {
                if (Str::of($property['type'])->startsWith('nf-')) {
                    continue;
                }

                $key = Arr::first(
                    array_keys($this->data->columns),
                    fn (int $key) => ($this->data->columns[$key]['id'] ?? null) === $property['id']
                );

                $column = Arr::only($property, ['id', 'name']);

                if (!is_null($key)) {
                    $this->data->columns[$key] = $column;
                } else {
                    $this->data->columns[] = $column;
                }
            }

            $this->integration->update(['data' => $this->data]);

            return $this->data->columns;
        });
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

    public function buildRow(array $submissionData, ?string $submittedAt = null): array
    {
        $formatter = (new FormSubmissionFormatter($this->integration->form, $submissionData))->useSignedUrlForFiles()->showHiddenFields()->outputStringsOnly();

        $fields = $formatter->getFieldsWithValue();

        return collect($this->data->columns)
            ->map(function (array $column) use ($fields, $submissionData, $submittedAt) {
                if (($column['kind'] ?? null) === self::SUBMISSION_ID) {
                    return isset($submissionData['submission_id']) ? (string) $submissionData['submission_id'] : '';
                }

                if (($column['kind'] ?? null) === self::SUBMITTED_AT) {
                    return $submittedAt === null
                        ? ''
                        : self::UNIX_EPOCH_AS_SHEETS_DATE + Carbon::parse($submittedAt)->getTimestamp() / 86400;
                }

                $field = Arr::first($fields, fn ($field) => $field['id'] === $column['id']);

                return $field ? $field['value'] : '';
            })
            ->toArray();
    }

    public function submit(array $submissionData, ?string $submittedAt = null, ?float $columnCheckDeadline = null): static
    {
        if ($submittedAt !== null && $columnCheckDeadline !== null && !in_array(self::SUBMITTED_AT, array_column($this->data->columns, 'kind'), true)) {
            $this->tryAddTimestampColumn($columnCheckDeadline);
        }

        $this->updateHeaders($this->data->spreadsheet_id);
        $this->addRow($this->data->spreadsheet_id, $this->buildRow($submissionData, $submittedAt));

        return $this;
    }

    private function tryAddTimestampColumn(float $deadline): void
    {
        $remaining = $deadline - hrtime(true) / 1e9;
        if ($remaining <= 0 || $this->data->columns === []) {
            return;
        }

        try {
            // Busy or customized sheets must not add a remote layout read on every submission.
            if (!Cache::add('sheets-timestamp-column-check:' . $this->integration->id, true, 60)) {
                return;
            }

            $stored = $this->integration->fresh();
            if (($stored?->data->spreadsheet_id ?? null) !== $this->data->spreadsheet_id
                || (string) $stored->oauth_id !== (string) $this->integration->oauth_id) {
                return;
            }
            $this->data->columns = array_map(fn ($column) => (array) $column, $stored->data->columns ?? []);
            if (in_array(self::SUBMITTED_AT, array_column($this->data->columns, 'kind'), true)) {
                return;
            }

            $index = count($this->data->columns);
            if ($index === 0 || $deadline - hrtime(true) / 1e9 <= 0) {
                return;
            }

            $id = $this->data->spreadsheet_id;
            $spreadsheet = $this->boundedDriver($deadline)->spreadsheets->get($id, [
                'fields' => 'sheets(properties(sheetId,title,gridProperties(columnCount)),merges,protectedRanges(range,namedRangeId),developerMetadata(metadataKey,metadataValue,location(dimensionRange)))',
            ]);
            $sheet = $spreadsheet->getSheets()[0] ?? null;
            $properties = $sheet?->getProperties();
            $sheetId = $properties?->getSheetId();
            $width = $properties?->getGridProperties()?->getColumnCount();
            if ($sheetId === null || $width === null || $index > $width) {
                return;
            }

            // Recover a completed remote setup if its local mapping could not be saved.
            foreach ($sheet->getDeveloperMetadata() ?? [] as $metadata) {
                if ($metadata->getMetadataKey() === self::COLUMN_METADATA
                    && $metadata->getMetadataValue() === (string) $this->integration->id
                    && $metadata->getLocation()?->getDimensionRange()?->getStartIndex() === $index) {
                    $this->persistTimestampColumn($index);
                    return;
                }
            }

            if ($deadline - hrtime(true) / 1e9 <= 0) {
                return;
            }

            // Only extend a contiguous response table. Check for values, formulas and validation
            // to its right, including rows with no header.
            if ($index < $width) {
                $title = str_replace("'", "''", $properties->getTitle());
                $firstColumn = $this->getColumnLetter($index + 1);
                $lastColumn = $this->getColumnLetter($width);
                $grid = $this->boundedDriver($deadline)->spreadsheets->get($id, [
                    'ranges' => ["'$title'!$firstColumn:$lastColumn"],
                    'fields' => 'sheets(properties(sheetId),data(startColumn,rowData(values(userEnteredValue,dataValidation))))',
                ]);
                $checkedSheet = $grid->getSheets()[0] ?? null;
                $data = $checkedSheet?->getData()[0] ?? null;
                if ($checkedSheet?->getProperties()?->getSheetId() !== $sheetId || $data?->getStartColumn() !== $index) {
                    return;
                }

                foreach ($data->getRowData() ?? [] as $row) {
                    foreach ($row->getValues() ?? [] as $cell) {
                        if ($cell->getUserEnteredValue() !== null || $cell->getDataValidation() !== null) {
                            return;
                        }
                    }
                }
            }

            foreach ($sheet->getMerges() ?? [] as $merge) {
                if (($merge->getStartColumnIndex() ?? 0) <= $index && $merge->getEndColumnIndex() > $index) {
                    return;
                }
            }

            foreach ($sheet->getProtectedRanges() ?? [] as $protection) {
                $range = $protection->getRange();
                if ($range === null || (($range->getStartColumnIndex() ?? 0) <= $index
                    && ($range->getEndColumnIndex() ?? PHP_INT_MAX) > $index)) {
                    return;
                }
            }

            if ($deadline - hrtime(true) / 1e9 <= 0) {
                return;
            }

            $this->initializeTimestampColumn($this->boundedDriver($deadline), $id, $sheetId, $index, markExisting: true, extendGrid: $width === $index);
            $this->persistTimestampColumn($index);
        } catch (Throwable $exception) {
            Log::warning('Could not safely add a Sheets submission timestamp column', [
                'integration_id' => $this->integration->id,
                'exception_type' => $exception::class,
            ]);
        }
    }

    private function persistTimestampColumn(int $index): void
    {
        DB::transaction(function () use ($index) {
            $stored = FormIntegration::whereKey($this->integration->id)->lockForUpdate()->firstOrFail();
            if (($stored->data->spreadsheet_id ?? null) !== $this->data->spreadsheet_id
                || (string) $stored->oauth_id !== (string) $this->integration->oauth_id) {
                return;
            }

            $columns = array_map(fn ($column) => (array) $column, $stored->data->columns ?? []);
            if (count($columns) === $index) {
                $columns[] = $this->timestampColumn();
                $this->data->columns = $columns;
                $this->integration->update(['data' => $this->data]);
            }
        });
    }

    private function boundedDriver(float $deadline): Sheets
    {
        $timeout = max(0.001, $deadline - hrtime(true) / 1e9);
        $client = clone $this->driver->getClient();
        $client->setHttpClient(new HttpClient([
            'timeout' => $timeout,
            'connect_timeout' => $timeout,
        ] + $client->getHttpClient()->getConfig()));

        return new Sheets($client);
    }

    private function timestampColumn(): array
    {
        return ['kind' => self::SUBMITTED_AT, 'name' => self::TIMESTAMP_HEADER];
    }

    private function initializeTimestampColumn(Sheets $driver, string $id, int $sheetId, int $index, bool $markExisting, bool $extendGrid = false): void
    {
        $range = ['sheetId' => $sheetId, 'startColumnIndex' => $index, 'endColumnIndex' => $index + 1];
        $requests = [
            ['updateCells' => [
                'start' => ['sheetId' => $sheetId, 'rowIndex' => 0, 'columnIndex' => $index],
                'rows' => [['values' => [['userEnteredValue' => ['stringValue' => self::TIMESTAMP_HEADER]]]]],
                'fields' => 'userEnteredValue',
            ]],
            ['repeatCell' => [
                'range' => [...$range, 'startRowIndex' => 1],
                'cell' => ['userEnteredFormat' => ['numberFormat' => ['type' => 'DATE_TIME', 'pattern' => 'yyyy-mm-dd hh:mm:ss']]],
                'fields' => 'userEnteredFormat.numberFormat',
            ]],
        ];

        if ($extendGrid) {
            array_unshift($requests, ['appendDimension' => ['sheetId' => $sheetId, 'dimension' => 'COLUMNS', 'length' => 1]]);
        }

        if ($markExisting) {
            $requests[] = ['createDeveloperMetadata' => ['developerMetadata' => [
                'metadataKey' => self::COLUMN_METADATA,
                'metadataValue' => (string) $this->integration->id,
                'location' => ['dimensionRange' => ['sheetId' => $sheetId, 'dimension' => 'COLUMNS', 'startIndex' => $index, 'endIndex' => $index + 1]],
                'visibility' => 'DOCUMENT',
            ]]];
        }

        $driver->spreadsheets->batchUpdate($id, new BatchUpdateSpreadsheetRequest(['requests' => $requests]));
    }

    public function addRow(string $id, array $values): static
    {
        $valueRange = new ValueRange([
            'values' => [$values],
        ]);

        $params = [
            'valueInputOption' => 'RAW',
        ];

        $this->driver
            ->spreadsheets_values
            ->append(
                $id,
                $this->buildRange($values),
                $valueRange,
                $params
            );

        return $this;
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
