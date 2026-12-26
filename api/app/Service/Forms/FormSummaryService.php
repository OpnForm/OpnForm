<?php

namespace App\Service\Forms;

use App\Models\Forms\Form;
use App\Models\Forms\FormSubmission;
use Generator;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FormSummaryService
{
    private const int TEXT_LIST_LIMIT = 10;
    private const int CACHE_TTL_MINUTES = 15;
    private const int MAX_SUBMISSIONS_FOR_SUMMARY = 10000;

    private readonly array $blockTypes;

    public function __construct()
    {
        $this->blockTypes = $this->loadBlockTypes();
    }

    private function loadBlockTypes(): array
    {
        $path = resource_path('data/forms/blocks_types.json');

        if (!File::exists($path)) {
            Log::warning('blocks_types.json not found, using empty config');

            return [];
        }

        $content = File::get($path);
        $decoded = json_decode($content, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            Log::warning('Failed to parse blocks_types.json: ' . json_last_error_msg());

            return [];
        }

        return $decoded;
    }

    public function generateSummary(
        Form $form,
        ?string $dateFrom = null,
        ?string $dateTo = null,
        string $status = 'completed'
    ): array {
        $cacheKey = $this->getCacheKey($form, $dateFrom, $dateTo, $status);

        return Cache::remember($cacheKey, self::CACHE_TTL_MINUTES * 60, function () use ($form, $dateFrom, $dateTo, $status): array {
            return $this->computeSummary($form, $dateFrom, $dateTo, $status);
        });
    }

    private function getFormSummaryCacheVersionKey(Form $form): string
    {
        return 'form_summary_version_' . $form->id;
    }

    private function getFormSummaryCacheVersion(Form $form): int
    {
        return (int) Cache::get($this->getFormSummaryCacheVersionKey($form), 0);
    }

    /**
     * Clear all summary cache entries for a form by incrementing its cache version
     */
    public function clearFormSummaryCache(Form $form): void
    {
        Cache::increment($this->getFormSummaryCacheVersionKey($form));
    }

    private function computeSummary(Form $form, ?string $dateFrom, ?string $dateTo, string $status): array
    {
        $query = $this->buildBaseQuery($form, $dateFrom, $dateTo, $status);
        $totalSubmissions = $query->count();

        if ($totalSubmissions === 0) {
            return [
                'total_submissions' => 0,
                'processed_submissions' => 0,
                'is_limited' => false,
                'fields' => [],
            ];
        }

        // Check if we need to limit submissions for performance
        $isLimited = $totalSubmissions > self::MAX_SUBMISSIONS_FOR_SUMMARY;
        $processedCount = min($totalSubmissions, self::MAX_SUBMISSIONS_FOR_SUMMARY);

        $inputProperties = $this->getInputProperties($form);

        // Initialize accumulators for each field
        $accumulators = [];
        foreach ($inputProperties as $prop) {
            $accumulators[$prop['id']] = $this->initializeAccumulator($prop);
        }

        // Process submissions in chunks for memory efficiency
        // Limited to MAX_SUBMISSIONS_FOR_SUMMARY most recent submissions
        $this->buildBaseQuery($form, $dateFrom, $dateTo, $status)
            ->select(['id', 'data', 'created_at'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::MAX_SUBMISSIONS_FOR_SUMMARY)
            ->chunk(1000, function ($submissions) use ($inputProperties, &$accumulators): void {
                foreach ($submissions as $submission) {
                    $data = $submission->getAttribute('data') ?? [];

                    // Ensure data is array (handle potential JSON parsing issues)
                    if (!is_array($data)) {
                        continue;
                    }

                    foreach ($inputProperties as $prop) {
                        $fieldId = $prop['id'];
                        $value = $data[$fieldId] ?? null;

                        if ($this->hasValue($value)) {
                            $this->accumulateValue($accumulators[$fieldId], $value, $prop, $submission->id);
                        }
                    }
                }
            });

        // Finalize and format results
        $fieldSummaries = [];
        foreach ($inputProperties as $prop) {
            $fieldSummaries[] = $this->finalizeField($prop, $accumulators[$prop['id']], $processedCount, $form->id);
        }

        return [
            'total_submissions' => $totalSubmissions,
            'processed_submissions' => $processedCount,
            'is_limited' => $isLimited,
            'fields' => $fieldSummaries,
        ];
    }

    /**
     * @param array<string, mixed> $property
     */
    private function initializeAccumulator(array $property): array
    {
        $summaryType = $this->getSummaryType($property['type'] ?? '');

        return match ($summaryType) {
            'distribution' => ['counts' => [], 'answered' => 0],
            'numeric_stats' => ['values' => [], 'answered' => 0],
            'rating' => ['values' => [], 'distribution' => [], 'answered' => 0],
            'boolean' => ['true' => 0, 'false' => 0, 'answered' => 0],
            'text_list' => ['values' => [], 'answered' => 0, 'value_count' => 0],
            'date_summary' => ['dates' => [], 'answered' => 0],
            'matrix' => ['rows' => [], 'answered' => 0],
            'payment' => ['total_amount' => 0, 'answered' => 0],
            default => ['answered' => 0],
        };
    }

    /**
     * @param array<string, mixed> $acc
     * @param array<string, mixed> $property
     */
    private function accumulateValue(array &$acc, mixed $value, array $property, int $submissionId): void
    {
        $summaryType = $this->getSummaryType($property['type'] ?? '');

        try {
            if ($summaryType === 'rating') {
                if ($this->accumulateRating($acc, $value, $property)) {
                    $acc['answered']++;
                }

                return;
            }

            $acc['answered']++;

            match ($summaryType) {
                'distribution' => $this->accumulateDistribution($acc, $value),
                'numeric_stats' => $this->accumulateNumeric($acc, $value),
                'boolean' => $this->accumulateBoolean($acc, $value),
                'text_list' => $this->accumulateText($acc, $value, $submissionId),
                'date_summary' => $this->accumulateDate($acc, $value),
                'matrix' => $this->accumulateMatrix($acc, $value),
                'payment' => $this->accumulatePayment($acc, $value),
                default => null,
            };
        } catch (\Throwable $e) {
            // Log but don't fail - user may have changed field type
            Log::debug('Summary accumulation error for field ' . ($property['id'] ?? 'unknown') . ': ' . $e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $acc
     */
    private function accumulateDistribution(array &$acc, mixed $value): void
    {
        // Handle multi_select (array) and single select (string)
        $values = is_array($value) ? $value : [$value];

        foreach ($values as $v) {
            // Convert to string for counting, handle objects/arrays gracefully
            if (is_array($v) || is_object($v)) {
                $v = json_encode($v);
            }

            $v = (string) $v;

            if ($v !== '' && $v !== 'null') {
                $acc['counts'][$v] = ($acc['counts'][$v] ?? 0) + 1;
            }
        }
    }

    /**
     * @param array<string, mixed> $acc
     */
    private function accumulateNumeric(array &$acc, mixed $value): void
    {
        // Handle string numbers, arrays with first value, etc.
        $numericValue = $this->extractNumericValue($value);

        if ($numericValue !== null) {
            $acc['values'][] = $numericValue;
        }
    }

    /**
     * @param array<string, mixed> $acc
     * @param array<string, mixed> $property
     */
    private function accumulateRating(array &$acc, mixed $value, array $property): bool
    {
        $numericValue = $this->extractNumericValue($value);

        if ($numericValue === null) {
            return false;
        }

        $maxRating = (int) ($property['rating_max_value'] ?? 5);
        $rating = (int) round($numericValue);

        if ($rating < 1 || $rating > $maxRating) {
            return false;
        }

        $acc['values'][] = $numericValue;
        $acc['distribution'][$rating] = ($acc['distribution'][$rating] ?? 0) + 1;

        return true;
    }

    /**
     * @param array<string, mixed> $acc
     */
    private function accumulateBoolean(array &$acc, mixed $value): void
    {
        // Handle various truthy/falsy representations
        $boolValue = $this->extractBooleanValue($value);
        $key = $boolValue ? 'true' : 'false';
        $acc[$key]++;
    }

    /**
     * @param array<string, mixed> $acc
     */
    private function accumulateText(array &$acc, mixed $value, int $submissionId, int $offset = 0): void
    {
        // Offsets count displayed items. A single upload field can span several pages.
        $items = is_array($value) && array_is_list($value) ? $value : [$value];
        foreach ($items as $item) {
            $text = $this->extractStringValue($item);
            if ($text === null) {
                continue;
            }

            $position = $acc['value_count']++;
            if ($position >= $offset && count($acc['values']) < self::TEXT_LIST_LIMIT) {
                $acc['values'][] = ['value' => $text, 'submission_id' => $submissionId];
            }
        }
    }

    /**
     * @param array<string, mixed> $acc
     */
    private function accumulateDate(array &$acc, mixed $value): void
    {
        $dateValue = $this->extractStringValue($value);

        if ($dateValue !== null) {
            $acc['dates'][] = $dateValue;
        }
    }

    /**
     * @param array<string, mixed> $acc
     */
    private function accumulateMatrix(array &$acc, mixed $value): void
    {
        // Matrix values are typically objects/arrays with row -> column mapping
        if (!is_array($value)) {
            return;
        }

        foreach ($value as $row => $column) {
            $acc['rows'][$row] ??= [];

            $columnKey = is_array($column) ? json_encode($column) : (string) $column;
            $acc['rows'][$row][$columnKey] = ($acc['rows'][$row][$columnKey] ?? 0) + 1;
        }
    }

    /**
     * @param array<string, mixed> $acc
     */
    private function accumulatePayment(array &$acc, mixed $value): void
    {
        if (is_array($value) && isset($value['amount'])) {
            $acc['total_amount'] += (float) $value['amount'];
        } elseif (is_numeric($value)) {
            $acc['total_amount'] += (float) $value;
        }
    }

    /**
     * Extract numeric value from various input types
     */
    private function extractNumericValue(mixed $value): ?float
    {
        if (is_numeric($value)) {
            return (float) $value;
        }

        if (is_string($value)) {
            $cleaned = preg_replace('/[^0-9.\-]/', '', $value);
            if (is_numeric($cleaned)) {
                return (float) $cleaned;
            }
        }

        if (is_array($value) && $value !== []) {
            // Try first element
            return $this->extractNumericValue(reset($value));
        }

        return null;
    }

    /**
     * Extract boolean value from various input types
     */
    private function extractBooleanValue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_string($value)) {
            $lower = strtolower($value);

            return in_array($lower, ['true', '1', 'yes', 'on'], true);
        }

        if (is_numeric($value)) {
            return (bool) $value;
        }

        return !empty($value);
    }

    /**
     * Extract string value from various input types
     */
    private function extractStringValue(mixed $value): ?string
    {
        if (is_string($value) && $value !== '') {
            return $value;
        }

        if (is_numeric($value)) {
            return (string) $value;
        }

        if (is_array($value)) {
            // For arrays, return JSON or first element
            if (count($value) === 1) {
                return $this->extractStringValue(reset($value));
            }

            return json_encode($value);
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        return null;
    }

    /**
     * @param array<string, mixed> $property
     * @param array<string, mixed> $acc
     */
    private function finalizeField(array $property, array $acc, int $total, int $formId): array
    {
        $summaryType = $this->getSummaryType($property['type'] ?? '');

        return [
            'id' => $property['id'],
            'name' => $property['name'] ?? 'Unnamed Field',
            'type' => $property['type'] ?? 'unknown',
            'answered_count' => $acc['answered'],
            'total_submissions' => $total,
            'summary_type' => $summaryType,
            'data' => $this->formatData($summaryType, $acc, $property, $formId),
        ];
    }

    /**
     * @param array<string, mixed> $property
     * @param array<string, mixed> $acc
     */
    private function formatData(string $summaryType, array $acc, array $property, int $formId): array
    {
        $fieldType = $property['type'] ?? '';

        return match ($summaryType) {
            'distribution' => $this->formatDistribution($acc),
            'numeric_stats' => $this->formatNumericStats($acc),
            'rating' => $this->formatRating($acc, $property),
            'boolean' => $this->formatBoolean($acc),
            'text_list' => $this->formatTextList($acc, $fieldType, $formId),
            'date_summary' => $this->formatDateSummary($acc),
            'matrix' => $this->formatMatrix($acc),
            'payment' => $this->formatPayment($acc),
            default => [],
        };
    }

    /**
     * @param array<string, mixed> $acc
     */
    private function formatDistribution(array $acc): array
    {
        $total = array_sum($acc['counts']);
        $distribution = [];

        // Sort by count descending
        arsort($acc['counts']);

        foreach ($acc['counts'] as $value => $count) {
            $distribution[] = [
                'value' => (string) $value,
                'count' => $count,
                'percentage' => $total > 0 ? round(($count / $total) * 100, 1) : 0,
            ];
        }

        return ['distribution' => $distribution];
    }

    /**
     * @param array<string, mixed> $acc
     */
    private function formatNumericStats(array $acc): array
    {
        if (empty($acc['values'])) {
            return ['average' => null, 'min' => null, 'max' => null, 'count' => 0];
        }

        return [
            'average' => round(array_sum($acc['values']) / count($acc['values']), 2),
            'min' => min($acc['values']),
            'max' => max($acc['values']),
            'count' => count($acc['values']),
        ];
    }

    /**
     * @param array<string, mixed> $acc
     * @param array<string, mixed> $property
     */
    private function formatRating(array $acc, array $property): array
    {
        $maxRating = $property['rating_max_value'] ?? 5;
        $stats = $this->formatNumericStats($acc);

        // Build distribution for all possible ratings
        $distribution = [];
        for ($i = 1; $i <= $maxRating; $i++) {
            $distribution[$i] = $acc['distribution'][$i] ?? 0;
        }

        return array_merge($stats, [
            'distribution' => $distribution,
            'max_rating' => $maxRating,
        ]);
    }

    /**
     * @param array<string, mixed> $acc
     */
    private function formatBoolean(array $acc): array
    {
        $total = $acc['true'] + $acc['false'];

        return [
            'distribution' => [
                [
                    'value' => 'Yes',
                    'count' => $acc['true'],
                    'percentage' => $total > 0 ? round(($acc['true'] / $total) * 100, 1) : 0,
                ],
                [
                    'value' => 'No',
                    'count' => $acc['false'],
                    'percentage' => $total > 0 ? round(($acc['false'] / $total) * 100, 1) : 0,
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $acc
     */
    private function formatTextList(array $acc, string $fieldType, int $formId, int $offset = 0): array
    {
        $values = $this->generateSignedFileUrls($acc['values'], $fieldType, $formId);

        return [
            'values' => $values,
            'displayed_count' => count($values),
            'total_count' => $acc['value_count'],
            'has_more' => $acc['value_count'] > $offset + self::TEXT_LIST_LIMIT,
            'next_offset' => $offset + self::TEXT_LIST_LIMIT,
        ];
    }

    /**
     * Generate signed URLs for file types (files, signature)
     * Values are objects: {value: string, submission_id: int}
     * @param mixed[][] $values
     */
    private function generateSignedFileUrls(array $values, string $fieldType, int $formId): array
    {
        if (!in_array($fieldType, ['files', 'signature'], true) || $formId <= 0) {
            return $values;
        }

        return array_map(function (array $item) use ($formId): array {
            if (empty($item['value'])) {
                return $item;
            }

            $item['value'] = URL::publicSignedRoute(
                'open.forms.submissions.file',
                [$formId, $item['value']],
                now()->addMinutes(10)
            );

            return $item;
        }, $values);
    }

    /**
     * @param array<string, mixed> $acc
     */
    private function formatDateSummary(array $acc): array
    {
        if (empty($acc['dates'])) {
            return ['earliest' => null, 'latest' => null, 'count' => 0];
        }

        $sorted = collect($acc['dates'])->sort()->values();

        return [
            'earliest' => $sorted->first(),
            'latest' => $sorted->last(),
            'count' => count($acc['dates']),
        ];
    }

    /**
     * @param array<string, mixed> $acc
     */
    private function formatMatrix(array $acc): array
    {
        $rowsData = [];

        foreach ($acc['rows'] as $row => $columns) {
            arsort($columns);
            $rowTotal = array_sum($columns);

            $rowsData[$row] = [
                'distribution' => collect($columns)->map(function ($count, $column) use ($rowTotal): array {
                    return [
                        'value' => $column,
                        'count' => $count,
                        'percentage' => $rowTotal > 0 ? round(($count / $rowTotal) * 100, 1) : 0,
                    ];
                })->values()->toArray(),
            ];
        }

        return ['rows' => $rowsData];
    }

    /**
     * @param array<string, mixed> $acc
     */
    private function formatPayment(array $acc): array
    {
        return [
            'total_amount' => round($acc['total_amount'], 2),
            'transaction_count' => $acc['answered'],
            'average_amount' => $acc['answered'] > 0
                ? round($acc['total_amount'] / $acc['answered'], 2)
                : 0,
        ];
    }

    /**
     * Get additional text values for "Load More" functionality
     */
    public function getFieldTextValues(
        Form $form,
        string $fieldId,
        int $offset = 0,
        ?string $dateFrom = null,
        ?string $dateTo = null,
        string $status = 'completed'
    ): ?array {
        // Find the field property
        $property = collect($form->properties)->firstWhere('id', $fieldId);

        if (!$property) {
            return null;
        }

        $query = $this->buildBaseQuery($form, $dateFrom, $dateTo, $status)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->toBase()
            ->select('id');

        // Count every matching item for exact totals, retaining only this page in PHP.
        $acc = ['value_count' => 0, 'values' => []];
        foreach ($this->fieldValues($query, $fieldId) as $submissionId => $value) {
            if ($this->hasValue($value)) {
                $this->accumulateText($acc, $value, $submissionId, $offset);
            }
        }

        return $this->formatTextList($acc, $property['type'] ?? '', $form->id, $offset);
    }

    private function fieldValues(Builder $query, string $fieldId): Generator
    {
        $connection = $query->getConnection();
        $driver = $connection instanceof Connection ? $connection->getDriverName() : null;
        // Only consecutive numeric keys can be stored in a JSON list. Keep "01" and "-1" literal.
        $index = filter_var($fieldId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
        $isIndex = $index !== false && (string) $index === $fieldId;

        if ($driver === 'pgsql') {
            if ($isIndex) {
                $query->selectRaw("CASE WHEN jsonb_typeof(data) = 'array' THEN data -> CAST(? AS integer)
                    ELSE data -> CAST(? AS text) END AS field_value", [$index, $fieldId]);
            } else {
                $query->selectRaw('data -> CAST(? AS text) AS field_value', [$fieldId]);
            }
        } elseif ($driver === 'sqlite') {
            // Match literal keys. json_each exposes booleans as 0/1 and json_quote can round
            // real numbers before PHP formats them for display in the summary.
            $query->selectRaw("(SELECT CASE type WHEN 'true' THEN 'true' WHEN 'false' THEN 'false'
                WHEN 'real' THEN printf('%!.17g', value)
                ELSE json_quote(value) END FROM json_each(data) WHERE CAST(key AS TEXT) = ? LIMIT 1) AS field_value", [$fieldId]);
        } elseif ($driver === 'mysql' || $driver === 'mariadb') {
            $path = '$.' . json_encode($fieldId, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($isIndex) {
                $query->selectRaw(
                    "JSON_EXTRACT(data, CASE WHEN JSON_TYPE(data) = 'ARRAY' THEN ? ELSE ? END) AS field_value",
                    ['$[' . $index . ']', $path]
                );
            } else {
                $query->selectRaw('JSON_EXTRACT(data, ?) AS field_value', [$path]);
            }
        } else {
            foreach ($query->addSelect('data')->cursor() as $row) {
                $data = json_decode($row->data, true);
                if (is_array($data)) {
                    yield $row->id => $data[$fieldId] ?? null;
                }
            }

            return;
        }

        foreach ($query->cursor() as $row) {
            if ($row->field_value !== null) {
                yield $row->id => json_decode($row->field_value, true);
            }
        }
    }

    private function getSummaryType(string $fieldType): string
    {
        if (empty($fieldType) || !isset($this->blockTypes[$fieldType])) {
            return 'text_list'; // Safe default
        }

        return $this->blockTypes[$fieldType]['summary_type'] ?? 'text_list';
    }

    private function hasValue(mixed $value): bool
    {
        if ($value === null || $value === '' || $value === []) {
            return false;
        }

        if (is_string($value) && (trim($value) === '' || $value === 'null')) {
            return false;
        }

        return true;
    }

    private function getInputProperties(Form $form): Collection
    {
        return collect($form->properties ?? [])->filter(function ($prop): bool {
            $type = $prop['type'] ?? null;

            if (!$type || !isset($this->blockTypes[$type])) {
                return false;
            }

            return ($this->blockTypes[$type]['is_input'] ?? false) === true;
        });
    }

    /** @return HasMany<FormSubmission, Form> */
    private function buildBaseQuery(Form $form, ?string $dateFrom, ?string $dateTo, string $status): HasMany
    {
        $query = $form->submissions();

        if ($status === 'completed') {
            $query->where('status', FormSubmission::STATUS_COMPLETED);
        } elseif ($status === 'partial') {
            $query->where('status', FormSubmission::STATUS_PARTIAL);
        }
        // 'all' = no status filter

        if ($dateFrom) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }

        if ($dateTo) {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        return $query;
    }

    private function getCacheKey(Form $form, ?string $dateFrom, ?string $dateTo, string $status): string
    {
        $version = $this->getFormSummaryCacheVersion($form);

        return sprintf(
            'form_summary_%d_v%d_%s_%s_%s_%d',
            $form->id,
            $version,
            $dateFrom ?? 'all',
            $dateTo ?? 'all',
            $status,
            $form->updated_at->timestamp ?? 0 // Invalidate when form is updated
        );
    }
}
