<?php

namespace App\Integrations\Google\Sheets;

use App\Integrations\Data\SpreadsheetData;
use App\Integrations\Google\Google;
use App\Integrations\Google\GoogleAuthenticationException;
use App\Models\Forms\Form;
use App\Models\Integration\FormIntegration;
use App\Service\Forms\FormSubmissionFormatter;
use Closure;
use Google\Exception as GoogleClientException;
use Google\Service\Exception as GoogleServiceException;
use Google\Service\Sheets;
use Google\Service\Sheets\BatchUpdateSpreadsheetRequest;
use Google\Service\Sheets\BatchUpdateValuesRequest;
use Google\Service\Sheets\GetSpreadsheetByDataFilterRequest;
use Google\Service\Sheets\Sheet;
use Google\Service\Sheets\Spreadsheet;
use Google\Service\Sheets\ValueRange;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class SpreadsheetManager
{
    private const string SUBMISSION_ID = 'submission_id';
    private const string SUBMITTED_AT = 'submitted_at';
    private const string TIMESTAMP_PENDING = 'timestamp_pending';
    private const string NEW_SHEET_TITLE = 'Sheet1';
    private const string TIMESTAMP_HEADER = 'Submitted at (UTC)';
    private const string COLUMN_METADATA = 'opnform_submission_timestamp';
    private const int UNIX_EPOCH_AS_SHEETS_DATE = 25569;

    protected Sheets $driver;
    protected SpreadsheetData $data;
    private ?string $sheetTitle = null;

    public function __construct(
        protected Google $google,
        protected FormIntegration $integration
    ) {
        try {
            $this->driver = new Sheets($google->getClient());
        } catch (GoogleAuthenticationException $e) {
            throw new SpreadsheetSyncException('oauth', $e->getMessage(), $e->requiresReconnect ? 401 : null);
        }

        $this->data = empty($this->integration->data)
            ? new SpreadsheetData()
            : new SpreadsheetData(
                url: $this->integration->data->url ?? '',
                spreadsheet_id: $this->integration->data->spreadsheet_id ?? '',
                columns: array_map(
                    fn ($column): array => (array) $column,
                    $this->integration->data->columns ?? []
                )
            );
    }

    public function get(string $id): Spreadsheet
    {
        return $this->sheetsRequest('spreadsheets.get', fn (): Spreadsheet => $this->driver->spreadsheets->get($id));
    }

    public function create(Form $form): Spreadsheet
    {
        $newWorkbook = $this->data->spreadsheet_id === '';
        if ($newWorkbook) {
            $workbook = new Spreadsheet([
                'properties' => ['title' => $form->title],
                'sheets' => [['properties' => ['sheetId' => 0, 'title' => self::NEW_SHEET_TITLE]]],
            ]);
            $spreadsheet = $this->sheetsRequest('spreadsheets.create', fn (): Spreadsheet => $this->driver->spreadsheets->create($workbook));

            $this->data->url = $spreadsheet->spreadsheetUrl;
            $this->data->spreadsheet_id = $spreadsheet->spreadsheetId;
            $this->data->columns = [
                ['id' => null, 'kind' => self::SUBMISSION_ID, 'name' => 'Submission ID'],
                $this->timestampColumn(0, pending: true),
            ];
            $this->integration->update(['data' => $this->data]);
            $this->sheetTitle = self::NEW_SHEET_TITLE;
        } else {
            $spreadsheet = $this->get($this->data->spreadsheet_id);
        }

        $pending = $this->pendingTimestampIndex($this->data->columns);
        if ($pending !== null && ($this->data->columns[0]['kind'] ?? null) === self::SUBMISSION_ID) {
            $column = $this->data->columns[$pending];
            $confirmed = false;
            if (!$newWorkbook) {
                [$this->sheetTitle, $confirmed] = $this->verifyTimestampColumn($spreadsheet->spreadsheetId, $column['sheet_id'], $pending);
            }
            if (!$confirmed) {
                $this->sheetsRequest('spreadsheets.batchUpdate', fn (): null => $this->initializeTimestampColumn(
                    $this->driver,
                    $spreadsheet->spreadsheetId,
                    $column['sheet_id'],
                    $pending
                ));
            }
            $this->saveTimestampColumn($pending, $column['sheet_id'], $this->timestampColumn($column['sheet_id']));
        }
        $this->updateHeaders($spreadsheet->spreadsheetId);

        return $spreadsheet;
    }

    public function buildColumns(): array
    {
        return DB::transaction(function (): ?array {
            $stored = FormIntegration::whereKey($this->integration->id)->lockForUpdate()->firstOrFail();
            // A concurrent submission may have already reserved the timestamp column.
            if (($stored->data->spreadsheet_id ?? null) === $this->data->spreadsheet_id) {
                $this->data->columns = array_map(fn ($column): array => (array) $column, $stored->data->columns ?? []);
            }

            foreach ($this->integration->form->properties as $property) {
                if (Str::of($property['type'])->startsWith('nf-')) {
                    continue;
                }

                $key = Arr::first(
                    array_keys($this->data->columns),
                    fn (int $key): bool => ($this->data->columns[$key]['id'] ?? null) === $property['id']
                );

                $column = Arr::only($property, ['id', 'name']);

                if ($key !== null) {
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
        $this->buildColumns();
        $columns = $this->writableColumns();

        $headers = array_map(
            fn (array $column): ?string => ($column['kind'] ?? null) === self::TIMESTAMP_PENDING ? null : $column['name'],
            $columns
        );

        $index = $this->timestampLayoutIndex($this->data->columns);
        if ($this->sheetTitle === null && $index !== null) {
            $layout = $this->data->columns[$index];
            [$title, $confirmed] = $this->verifyTimestampColumn($id, $layout['sheet_id'], $index);
            if (!$confirmed && $layout['kind'] === self::SUBMITTED_AT) {
                throw new SpreadsheetSyncException('spreadsheets.getByDataFilter', 'The Google Sheets submission date column could not be found.');
            }
            $this->sheetTitle = $title;
        }

        return $this->setHeaders($id, $headers);
    }

    protected function setHeaders(string $id, array $headers): static
    {
        $valueRange = new ValueRange([
            'values' => [array_map(fn ($header): string => $header ?? ValueRange::NULL_VALUE, $headers)],
        ]);

        $valueRange->setRange(
            $this->buildRange($headers)
        );

        $body = new BatchUpdateValuesRequest([
            'valueInputOption' => 'RAW',
            'data' => [$valueRange]
        ]);

        $this->sheetsRequest('spreadsheets.values.batchUpdate', fn (): Sheets\BatchUpdateValuesResponse => $this->driver->spreadsheets_values->batchUpdate($id, $body));

        return $this;
    }

    public function buildRow(array $submissionData, ?string $submittedAt = null): array
    {
        $formatter = (new FormSubmissionFormatter($this->integration->form, $submissionData))->useSignedUrlForFiles()->showHiddenFields()->outputStringsOnly();

        $fields = $formatter->getFieldsWithValue();

        return collect($this->writableColumns())
            ->map(function (array $column) use ($fields, $submissionData, $submittedAt): mixed {
                if (($column['kind'] ?? null) === self::TIMESTAMP_PENDING) {
                    return null;
                }
                if (($column['kind'] ?? null) === self::SUBMISSION_ID) {
                    return isset($submissionData['submission_id']) ? (string) $submissionData['submission_id'] : '';
                }

                if (($column['kind'] ?? null) === self::SUBMITTED_AT) {
                    return $submittedAt === null
                        ? ''
                        : self::UNIX_EPOCH_AS_SHEETS_DATE + Carbon::parse($submittedAt)->getTimestamp() / 86400;
                }

                $field = Arr::first($fields, fn ($field): bool => $field['id'] === $column['id']);

                return $field ? $field['value'] : '';
            })
            ->toArray();
    }

    /**
     * @param array<string, mixed> $submissionData
     */
    public function submit(array $submissionData, ?string $submittedAt = null, ?float $columnCheckDeadline = null): static
    {
        $this->sheetTitle = null;
        if ($submittedAt !== null && $columnCheckDeadline !== null && !in_array(self::SUBMITTED_AT, array_column($this->data->columns, 'kind'), true)) {
            $this->tryAddTimestampColumn($columnCheckDeadline, $submissionData['submission_id'] ?? null);
        }

        $this->updateHeaders($this->data->spreadsheet_id);
        $this->addRow($this->data->spreadsheet_id, $this->buildRow($submissionData, $submittedAt));

        return $this;
    }

    private function tryAddTimestampColumn(float $deadline, int|string|null $submissionId): void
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
            $this->data->columns = array_map(fn ($column): array => (array) $column, $stored->data->columns ?? []);
            if (in_array(self::SUBMITTED_AT, array_column($this->data->columns, 'kind'), true)) {
                return;
            }

            $pending = $this->pendingTimestampIndex($this->data->columns);
            $index = $pending ?? count($this->data->columns);
            if ($index === 0 || $deadline - hrtime(true) / 1e9 <= 0) {
                return;
            }

            $id = $this->data->spreadsheet_id;
            $spreadsheet = $this->sheetsRequest('spreadsheets.get', fn (): Spreadsheet => $this->boundedDriver($deadline)->spreadsheets->get($id, [
                'fields' => 'sheets(properties(sheetId,title,index,hidden,gridProperties(columnCount)),merges,protectedRanges(range,namedRangeId))',
            ]));
            $sheet = $pending === null
                ? collect($spreadsheet->getSheets())
                    ->reject(fn ($candidate): ?bool => $candidate->getProperties()?->getHidden())
                    ->sortBy(fn ($candidate): int => $candidate->getProperties()?->getIndex() ?? 0)
                    ->first()
                : $this->findSheet($spreadsheet, $this->data->columns[$pending]['sheet_id']);
            $properties = $sheet?->getProperties();
            $sheetId = $properties?->getSheetId();
            $width = $properties?->getGridProperties()?->getColumnCount();
            $title = $properties?->getTitle();
            if ($sheetId === null || $title === null || $width === null || $index > $width) {
                return;
            }

            // The local reservation is committed before the Google call. Its marker is
            // needed when the remote setup finished but its response was lost.
            if ($pending !== null && $deadline - hrtime(true) / 1e9 > 0) {
                [$title, $confirmed] = $this->verifyTimestampColumn($id, $sheetId, $index, $deadline);
                if ($confirmed) {
                    if ($this->saveTimestampColumn($index, $sheetId, $this->timestampColumn($sheetId))) {
                        $this->sheetTitle = $title;
                    }

                    return;
                }
            }

            if ($deadline - hrtime(true) / 1e9 <= 0) {
                return;
            }

            // Only extend a contiguous response table. Check for values, formulas and validation
            // to its right, including rows with no header.
            if ($index < $width) {
                $firstColumn = $this->getColumnLetter($index + 1);
                $lastColumn = $pending === null ? $this->getColumnLetter($width) : $firstColumn;
                $grid = $this->sheetsRequest('spreadsheets.get', fn (): Spreadsheet => $this->boundedDriver($deadline)->spreadsheets->get($id, [
                    'ranges' => [$this->sheetRange("{$firstColumn}:{$lastColumn}", $title)],
                    'fields' => 'sheets(properties(sheetId),data(startColumn,rowData(values(userEnteredValue,effectiveValue,dataValidation))))',
                ]));
                $checkedSheet = $grid->getSheets()[0] ?? null;
                $data = $checkedSheet?->getData()[0] ?? null;
                if ($checkedSheet?->getProperties()?->getSheetId() !== $sheetId || $data?->getStartColumn() !== $index) {
                    return;
                }

                foreach ($data->getRowData() ?? [] as $row) {
                    foreach ($row->getValues() ?? [] as $cell) {
                        if ($cell->getUserEnteredValue() !== null || $cell->getEffectiveValue() !== null || $cell->getDataValidation() !== null) {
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

            if ($deadline - hrtime(true) / 1e9 <= 0
                || !$this->saveTimestampColumn($index, $sheetId, $this->timestampColumn($sheetId, pending: true))) {
                return;
            }

            $this->sheetTitle = $title;
            try {
                if ($deadline - hrtime(true) / 1e9 <= 0) {
                    if ($pending === null) {
                        if ($this->saveTimestampColumn($index, $sheetId, null)) {
                            $this->sheetTitle = null;
                        }
                    }
                    return;
                }

                $this->initializeTimestampColumn($this->boundedDriver($deadline), $id, $sheetId, $index, extendGrid: $width === $index);
            } catch (GoogleClientException | GuzzleException $exception) {
                // On an explicit rejection the range was left untouched. Ambiguous failures
                // keep the reservation so later form fields cannot claim an in-flight slot.
                if ($pending === null && $exception instanceof GoogleServiceException
                    && in_array($exception->getCode(), [400, 401, 403, 404, 429], true)) {
                    if ($this->saveTimestampColumn($index, $sheetId, null)) {
                        $this->sheetTitle = null;
                    }
                }
                throw SpreadsheetSyncException::forRequest('spreadsheets.batchUpdate', $exception);
            }

            $this->saveTimestampColumn($index, $sheetId, $this->timestampColumn($sheetId));
        } catch (Throwable $exception) {
            if ($exception instanceof SpreadsheetSyncException && $exception->requiresReconnect()) {
                throw $exception;
            }
            Log::warning('Could not safely add a Sheets submission timestamp column', [
                'integration_id' => $this->integration->id,
                'submission_id' => $submissionId,
                'exception_type' => $exception::class,
                ...($exception instanceof SpreadsheetSyncException ? $exception->eventData() : []),
            ]);
        }
    }

    private function saveTimestampColumn(int $index, int $sheetId, ?array $replacement): bool
    {
        return DB::transaction(function () use ($index, $sheetId, $replacement): bool {
            $stored = FormIntegration::whereKey($this->integration->id)->lockForUpdate()->firstOrFail();
            if (($stored->data->spreadsheet_id ?? null) !== $this->data->spreadsheet_id
                || (string) $stored->oauth_id !== (string) $this->integration->oauth_id) {
                return false;
            }

            $columns = array_map(fn ($column): array => (array) $column, $stored->data->columns ?? []);
            $pending = $this->pendingTimestampIndex($columns);
            if (in_array(self::SUBMITTED_AT, array_column($columns, 'kind'), true)
                || ($pending === null ? count($columns) !== $index : $pending !== $index || $columns[$pending]['sheet_id'] !== $sheetId)) {
                return false;
            }

            if ($replacement === null) {
                if ($pending !== $index || count($columns) !== $index + 1) {
                    return false;
                }
                array_pop($columns);
            } else {
                $columns[$index] = $replacement;
            }

            $this->data->columns = $columns;
            $this->integration->update(['data' => $this->data]);

            return true;
        });
    }

    private function findSheet(Spreadsheet $spreadsheet, int $sheetId): ?Sheet
    {
        // The Google client leaves omitted fields null, including repeated fields.
        return Arr::first(
            (array) $spreadsheet->getSheets(),
            fn (Sheet $sheet): bool => $this->matchesSheetId($sheet->getProperties(), $sheetId)
        );
    }

    private function matchesSheetId(?Sheets\SheetProperties $properties, int $sheetId): bool
    {
        return $properties?->getSheetId() === $sheetId;
    }

    /** @return array{string, bool} */
    private function verifyTimestampColumn(string $id, int $sheetId, int $index, ?float $deadline = null): array
    {
        $fields = implode(',', [
            'sheets.properties.sheetId',
            'sheets.properties.title',
            'sheets.data.columnMetadata.developerMetadata.metadataKey',
            'sheets.data.columnMetadata.developerMetadata.metadataValue',
            'sheets.data.columnMetadata.developerMetadata.location.dimensionRange',
        ]);
        $spreadsheet = $this->sheetsRequest('spreadsheets.getByDataFilter', fn (): Spreadsheet => $this->boundedDriver($deadline ?? hrtime(true) / 1e9 + 5)->spreadsheets->getByDataFilter(
            $id,
            new GetSpreadsheetByDataFilterRequest(['dataFilters' => [['gridRange' => [
                'sheetId' => $sheetId, 'startRowIndex' => 0, 'endRowIndex' => 1,
            ]]]]),
            ['fields' => $fields],
        ));
        $sheet = $this->findSheet($spreadsheet, $sheetId);
        $title = $sheet?->getProperties()?->getTitle();
        if ($title === null) {
            throw new SpreadsheetSyncException('spreadsheets.getByDataFilter', 'The Google Sheets response tab is no longer available.');
        }

        $confirmed = false;
        foreach ((array) $sheet->getData() as $data) {
            foreach ((array) $data->getColumnMetadata() as $column) {
                foreach ((array) $column->getDeveloperMetadata() as $metadata) {
                    if ($metadata->getMetadataKey() !== self::COLUMN_METADATA
                        || $metadata->getMetadataValue() !== $this->timestampMetadataValue($index)) {
                        continue;
                    }
                    if (!$this->matchesColumn($metadata->getLocation(), $sheetId, $index)) {
                        throw new SpreadsheetSyncException('spreadsheets.getByDataFilter', 'The Google Sheets submission date column has been moved.');
                    }
                    $confirmed = true;
                }
            }
        }

        return [$title, $confirmed];
    }

    // Google omits location or dimensionRange for metadata that isn't tied to a column.
    private function matchesColumn(?Sheets\DeveloperMetadataLocation $location, int $sheetId, int $index): bool
    {
        $range = $location?->getDimensionRange();
        // The Google client leaves an omitted zero sheet ID null despite its int annotation.
        $rangeSheetId = $range?->getSheetId() ?? 0;

        return $range?->getDimension() === 'COLUMNS'
            && $rangeSheetId === $sheetId
            && $range->getStartIndex() === $index;
    }

    private function timestampLayoutIndex(array $columns): ?int
    {
        return Arr::first(array_keys($columns), fn ($index): bool => in_array($columns[$index]['kind'] ?? null, [self::SUBMITTED_AT, self::TIMESTAMP_PENDING], true));
    }

    private function pendingTimestampIndex(array $columns): ?int
    {
        return Arr::first(array_keys($columns), fn ($index): bool => ($columns[$index]['kind'] ?? null) === self::TIMESTAMP_PENDING);
    }

    private function writableColumns(): array
    {
        $columns = $this->data->columns;
        if ($this->pendingTimestampIndex($columns) === count($columns) - 1) {
            array_pop($columns);
        }

        return $columns;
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

    private function timestampColumn(int $sheetId, bool $pending = false): array
    {
        return [
            'id' => null,
            'kind' => $pending ? self::TIMESTAMP_PENDING : self::SUBMITTED_AT,
            'name' => self::TIMESTAMP_HEADER,
            'sheet_id' => $sheetId,
        ];
    }

    private function timestampMetadataValue(int $index): string
    {
        return $this->integration->id . ':' . $index;
    }

    private function sheetRange(string $range, ?string $title): string
    {
        return $title === null ? $range : "'" . str_replace("'", "''", $title) . "'!" . $range;
    }

    private function initializeTimestampColumn(Sheets $driver, string $id, int $sheetId, int $index, bool $extendGrid = false): void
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

        $requests[] = ['createDeveloperMetadata' => ['developerMetadata' => [
            'metadataKey' => self::COLUMN_METADATA,
            'metadataValue' => $this->timestampMetadataValue($index),
            'location' => ['dimensionRange' => ['sheetId' => $sheetId, 'dimension' => 'COLUMNS', 'startIndex' => $index, 'endIndex' => $index + 1]],
            'visibility' => 'DOCUMENT',
        ]]];

        $driver->spreadsheets->batchUpdate($id, new BatchUpdateSpreadsheetRequest(['requests' => $requests]));
    }

    public function addRow(string $id, array $values): static
    {
        $valueRange = new ValueRange([
            'values' => [array_map(fn ($value): mixed => $value ?? ValueRange::NULL_VALUE, $values)],
        ]);

        $params = [
            'valueInputOption' => 'RAW',
        ];

        $this->sheetsRequest('spreadsheets.values.append', fn (): Sheets\AppendValuesResponse => $this->driver->spreadsheets_values->append(
            $id,
            $this->buildRange($values),
            $valueRange,
            $params
        ));

        return $this;
    }

    private function sheetsRequest(string $operation, Closure $request): mixed
    {
        try {
            return $request();
        } catch (GoogleClientException | GuzzleException $exception) {
            throw SpreadsheetSyncException::forRequest($operation, $exception);
        }
    }

    protected function buildRange(array $values): string
    {
        $columnsCount = count($values);
        $endColumn = $this->getColumnLetter($columnsCount);
        return $this->sheetRange("A1:{$endColumn}1", $this->sheetTitle);
    }

    protected function getColumnLetter(int $columnIndex): string
    {
        $columnLetter = '';
        while ($columnIndex > 0) {
            $columnIndex--;
            $columnLetter = chr(65 + ($columnIndex % 26)) . $columnLetter;
            $columnIndex = (int) ($columnIndex / 26);
        }
        return $columnLetter;
    }
}
