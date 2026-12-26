<?php

namespace App\Service\Forms;

use App\Models\Forms\Form;
use App\Models\Forms\FormSubmission;
use App\Service\Formulas\ComputedVariableEvaluator;
use Illuminate\Support\Facades\DB;
use Stringable;

class FormLogicConditionChecker
{
    private ?array $computedValues = null;

    /** One checker belongs to one fixed set of answers, such as a validation or prefill pass. */
    public function __construct(private array $formData, private readonly ?Form $form = null)
    {
    }

    public static function conditionsMet(?array $conditions, array $formData): bool
    {
        return (new self($formData))->matches($conditions);
    }

    public static function conditionsMetWithForm(?array $conditions, array $formData, ?Form $form): bool
    {
        return (new self($formData, $form))->matches($conditions);
    }

    public function matches(?array $conditions): bool
    {
        if ($this->computedValues === null && $this->form) {
            $variables = $this->form->getAttribute('computed_variables') ?? [];

            // Submission input must never override a declared variable, even in a dependent formula.
            foreach ($variables as $variable) {
                unset($this->formData[$variable['id']]);
            }
            $this->computedValues = (new ComputedVariableEvaluator($variables, $this->formData))->evaluateAll();
        }

        return $this->conditionsAreMet($conditions);
    }

    /**
     * Get value for a field or computed variable
     */
    private function getValue(string $fieldId): mixed
    {
        if ($this->computedValues !== null && array_key_exists($fieldId, $this->computedValues)) {
            return $this->computedValues[$fieldId];
        }

        return $this->formData[$fieldId] ?? null;
    }

    /**
     * Resolve mention references in a condition value.
     * Single mention with no surrounding text returns the raw field value (preserving type).
     * Mixed content or multiple mentions resolves to a plain-text string.
     */
    private function resolveConditionValue(string|int|float|bool|array|null $value): mixed
    {
        if (!is_string($value) || !str_contains($value, 'mention-field-id')) {
            return $value;
        }

        preg_match_all('/mention-field-id="([^"]+)"/', $value, $matches);
        $mentionCount = count($matches[1]);

        if ($mentionCount === 1) {
            $withoutSpan = preg_replace('/<span[^>]*mention[^>]*>.*?<\/span>/s', '', $value);

            if (trim($withoutSpan) === '') {
                $fieldId = $matches[1][0];
                $resolvedValue = $this->getValue($fieldId);

                if ($resolvedValue !== null) {
                    return $resolvedValue;
                }

                if (preg_match('/mention-fallback="([^"]*)"/', $value, $fb) && $fb[1] !== '') {
                    return $fb[1];
                }

                return null;
            }
        }

        $data = collect($this->formData)
            ->map(fn ($val, $id): array => ['id' => $id, 'value' => $val])
            ->values()
            ->toArray();

        $parser = new \App\Open\MentionParser($value, $data, $this->computedValues ?? []);

        return $parser->parseAsText();
    }

    private function conditionsAreMet(?array $conditions): bool
    {
        if (!$conditions) {
            return false;
        }

        // If it's not a group, just a single condition
        if (!isset($conditions['operatorIdentifier'])) {
            $fieldId = $conditions['value']['property_meta']['id'] ?? null;
            $value = $fieldId ? $this->getValue($fieldId) : null;

            $condition = $conditions['value'];
            if (isset($condition['value'])) {
                $condition['value'] = $this->resolveConditionValue($condition['value']);
            }

            return $this->propertyConditionMet($condition, $value);
        }

        if (in_array($conditions['operatorIdentifier'], ['and', 'or'], true)
            && (!is_array($conditions['children'] ?? null) || $conditions['children'] === [])) {
            return false;
        }

        if ($conditions['operatorIdentifier'] === 'and') {
            $isvalid = true;
            foreach ($conditions['children'] as $childrenCondition) {
                if (!$this->conditionsAreMet($childrenCondition)) {
                    $isvalid = false;
                    break;
                }
            }

            return $isvalid;
        }
        if ($conditions['operatorIdentifier'] === 'or') {
            $isvalid = false;
            foreach ($conditions['children'] as $childrenCondition) {
                if ($this->conditionsAreMet($childrenCondition)) {
                    $isvalid = true;
                    break;
                }
            }

            return $isvalid;
        }

        throw new \Exception('Unexcepted operatorIdentifier:' . $conditions['operatorIdentifier']);
    }

    /**
     * @param array<string, mixed> $propertyCondition
     */
    private function propertyConditionMet(array $propertyCondition, string|int|float|bool|array|Stringable|null $value): bool
    {
        $type = $propertyCondition['property_meta']['type'] ?? null;
        $fieldId = $propertyCondition['property_meta']['id'] ?? '';

        // Handle computed variables (cv_ prefix)
        if (str_starts_with($fieldId, 'cv_') || $type === 'computed') {
            return $this->computedVariableConditionMet($propertyCondition, $value);
        }

        switch ($type) {
            case 'text':
            case 'url':
            case 'email':
            case 'phone_number':
                return $this->textConditionMet($propertyCondition, $value);
            case 'number':
            case 'rating':
            case 'scale':
            case 'slider':
                return $this->numberConditionMet($propertyCondition, $value);
            case 'checkbox':
                return $this->checkboxConditionMet($propertyCondition, $value);
            case 'select':
                return $this->selectConditionMet($propertyCondition, $value);
            case 'date':
                return $this->dateConditionMet($propertyCondition, $value);
            case 'multi_select':
                return $this->multiSelectConditionMet($propertyCondition, $value);
            case 'files':
                return $this->filesConditionMet($propertyCondition, $value);
            case 'matrix':
                return $this->matrixConditionMet($propertyCondition, $value);
            case 'payment':
                return $this->paymentConditionMet($propertyCondition, $value);
        }

        return false;
    }

    /**
     * Handle conditions for computed variables
     * Computed variables can be numbers, text, or booleans
     * @param array<string, mixed> $propertyCondition
     */
    private function computedVariableConditionMet(array $propertyCondition, string|int|float|bool|array|Stringable|null $value): bool
    {
        $operator = $propertyCondition['operator'] ?? null;

        // Check if value is numeric and use number conditions
        if (is_numeric($value)) {
            return $this->numberConditionMet($propertyCondition, $value);
        }

        // Check if value is boolean
        if (is_bool($value)) {
            return match ($operator) {
                'equals' => $value === ($propertyCondition['value'] ?? null),
                'does_not_equal' => $value !== ($propertyCondition['value'] ?? null),
                'is_checked' => $value === true,
                'is_not_checked' => $value === false,
                default => false
            };
        }

        // Default to text conditions
        return $this->textConditionMet($propertyCondition, $value);
    }

    /**
     * @param array<string, mixed> $condition
     */
    private function checkEquals(array $condition, string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        if (!isset($condition['value'])) {
            return false;
        }
        // For numeric values, convert to numbers before comparison
        if (
            $this->areValidNumbers($condition, $fieldValue) &&
            is_numeric($condition['value']) &&
            is_numeric($fieldValue)
        ) {
            return (float) $condition['value'] === (float) $fieldValue;
        }

        return $condition['value'] === $fieldValue;
    }

    /**
     * @param array<string, mixed> $condition
     */
    private function checkContains(array $condition, string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        if (!isset($condition['value'])) {
            return false;
        }
        if (is_array($fieldValue)) {
            return in_array($condition['value'], $fieldValue);
        }
        if (!is_string($fieldValue)) {
            return false;
        }
        if (!is_string($condition['value'])) {
            return false;
        }
        return \Illuminate\Support\Str::contains($fieldValue, $condition['value']);
    }

    /**
     * @param array<string, mixed> $condition
     */
    private function checkMatrixContains(array $condition, string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        if (!isset($condition['value']) || !is_array($condition['value'])) {
            return false;
        }
        if (!is_array($fieldValue)) {
            return false;
        }

        foreach ($condition['value'] as $key => $value) {
            // Skip rows that don't exist in the field value
            if (!array_key_exists($key, $fieldValue)) {
                continue;
            }
            // If any row matches, return true (contains semantics)
            if ($condition['value'][$key] == $fieldValue[$key]) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<string, mixed> $condition
     */
    private function checkMatrixEquals(array $condition, string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        if (!isset($condition['value'])) {
            return false;
        }
        if (!is_array($fieldValue)) {
            return false;
        }
        foreach ($condition['value'] as $key => $value) {
            // Check if the key exists in the field value before comparing
            if (!array_key_exists($key, $fieldValue)) {
                return false;
            }
            if ($condition['value'][$key] !== $fieldValue[$key]) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param array<string, mixed> $condition
     */
    private function checkListContains(array $condition, string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        if ($fieldValue === null) {
            return false;
        }

        if (!is_array($fieldValue)) {
            return $this->checkEquals($condition, $fieldValue);
        }

        if (!isset($condition['value'])) {
            return false;
        }
        if (is_array($condition['value'])) {
            return count(array_intersect($condition['value'], $fieldValue)) === count($condition['value']);
        }
        return in_array($condition['value'], $fieldValue);
    }

    /**
     * @param array<string, mixed> $condition
     */
    private function checkStartsWith(array $condition, string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        if (!isset($condition['value'])) {
            return false;
        }
        if (!is_string($fieldValue) || !is_string($condition['value'])) {
            return false;
        }
        return str_starts_with($fieldValue, $condition['value']);
    }

    /**
     * @param array<string, mixed> $condition
     */
    private function checkEndsWith(array $condition, string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        if (!isset($condition['value'])) {
            return false;
        }
        if (!is_string($fieldValue) || !is_string($condition['value'])) {
            return false;
        }
        return str_ends_with($fieldValue, $condition['value']);
    }

    private function checkIsEmpty(string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        if (is_array($fieldValue)) {
            return count($fieldValue) === 0;
        }

        return $fieldValue === '' || $fieldValue === null;
    }

    /**
     * Helper function to check if values are valid for numeric comparison
     * @param array<string, mixed> $condition
     */
    private function areValidNumbers(array $condition, string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        return isset($condition['value']) &&
            $fieldValue !== null &&
            $fieldValue !== '' &&
            is_numeric($condition['value']) &&
            is_numeric($fieldValue);
    }

    /**
     * @param array<string, mixed> $condition
     */
    private function checkGreaterThan(array $condition, string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        if (!$this->areValidNumbers($condition, $fieldValue)) {
            return false;
        }
        return (float) $fieldValue > (float) $condition['value'];
    }

    /**
     * @param array<string, mixed> $condition
     */
    private function checkGreaterThanEqual(array $condition, string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        if (!$this->areValidNumbers($condition, $fieldValue)) {
            return false;
        }
        return (float) $fieldValue >= (float) $condition['value'];
    }

    /**
     * @param array<string, mixed> $condition
     */
    private function checkLessThan(array $condition, string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        if (!$this->areValidNumbers($condition, $fieldValue)) {
            return false;
        }
        return (float) $fieldValue < (float) $condition['value'];
    }

    /**
     * @param array<string, mixed> $condition
     */
    private function checkLessThanEqual(array $condition, string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        if (!$this->areValidNumbers($condition, $fieldValue)) {
            return false;
        }
        return (float) $fieldValue <= (float) $condition['value'];
    }

    private function checkPastWeek(string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        if (!$fieldValue) {
            return false;
        }
        $fieldDate = date('Y-m-d', strtotime($fieldValue));

        return $fieldDate <= now()->toDateString() && $fieldDate >= now()->subDays(7)->toDateString();
    }

    private function checkPastMonth(string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        if (!$fieldValue) {
            return false;
        }
        $fieldDate = date('Y-m-d', strtotime($fieldValue));

        return $fieldDate <= now()->toDateString() && $fieldDate >= now()->subMonths(1)->toDateString();
    }

    private function checkPastYear(string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        if (!$fieldValue) {
            return false;
        }
        $fieldDate = date('Y-m-d', strtotime($fieldValue));

        return $fieldDate <= now()->toDateString() && $fieldDate >= now()->subYears(1)->toDateString();
    }

    private function checkNextWeek(string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        if (!$fieldValue) {
            return false;
        }
        $fieldDate = date('Y-m-d', strtotime($fieldValue));

        return $fieldDate >= now()->toDateString() && $fieldDate <= now()->addDays(7)->toDateString();
    }

    private function checkNextMonth(string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        if (!$fieldValue) {
            return false;
        }
        $fieldDate = date('Y-m-d', strtotime($fieldValue));

        return $fieldDate >= now()->toDateString() && $fieldDate <= now()->addMonths(1)->toDateString();
    }

    private function checkNextYear(string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        if (!$fieldValue) {
            return false;
        }
        $fieldDate = date('Y-m-d', strtotime($fieldValue));

        return $fieldDate >= now()->toDateString() && $fieldDate <= now()->addYears(1)->toDateString();
    }

    /**
     * @param array<string, mixed> $condition
     */
    private function checkAtLeastXDaysAgo(array $condition, string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        if (!$fieldValue || !$condition['value']) {
            return false;
        }

        // Validate date is valid
        $timestamp = strtotime($fieldValue);
        if ($timestamp === false) {
            return false;
        }
        $fieldDate = date('Y-m-d', $timestamp);

        // Validate days is a valid positive number
        if (!is_numeric($condition['value'])) {
            return false;
        }
        $daysBefore = (int) $condition['value'];
        if ($daysBefore < 0) {
            return false;
        }

        // Create target date by subtracting days from today
        $targetDate = now()->subDays($daysBefore)->toDateString();

        // Return true if fieldDate is on or before the target date (X days before today)
        return $fieldDate <= $targetDate;
    }

    /**
     * @param array<string, mixed> $condition
     */
    private function checkAtLeastXDaysFromNow(array $condition, string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        if (!$fieldValue || !$condition['value']) {
            return false;
        }

        // Validate date is valid
        $timestamp = strtotime($fieldValue);
        if ($timestamp === false) {
            return false;
        }
        $fieldDate = date('Y-m-d', $timestamp);

        // Validate days is a valid positive number
        if (!is_numeric($condition['value'])) {
            return false;
        }
        $daysAfter = (int) $condition['value'];
        if ($daysAfter < 0) {
            return false;
        }

        // Create target date by adding days to today
        $targetDate = now()->addDays($daysAfter)->toDateString();

        // Return true if fieldDate is on or after the target date (X days after today)
        return $fieldDate >= $targetDate;
    }

    /**
     * @param array<string, mixed> $condition
     */
    private function checkWithinPastXDays(array $condition, string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        if (!$fieldValue || !$condition['value']) {
            return false;
        }

        // Validate date is valid
        $timestamp = strtotime($fieldValue);
        if ($timestamp === false) {
            return false;
        }
        $fieldDate = date('Y-m-d', $timestamp);

        // Validate days is a valid positive number
        if (!is_numeric($condition['value'])) {
            return false;
        }
        $daysBefore = (int) $condition['value'];
        if ($daysBefore < 0) {
            return false;
        }

        // Create target date by subtracting days from today
        $targetDate = now()->subDays($daysBefore)->toDateString();
        $today = now()->toDateString();

        // Return true if fieldDate is between target date (X days ago) and today (inclusive)
        return $fieldDate >= $targetDate && $fieldDate <= $today;
    }

    /**
     * @param array<string, mixed> $condition
     */
    private function checkWithinNextXDays(array $condition, string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        if (!$fieldValue || !$condition['value']) {
            return false;
        }

        // Validate date is valid
        $timestamp = strtotime($fieldValue);
        if ($timestamp === false) {
            return false;
        }
        $fieldDate = date('Y-m-d', $timestamp);

        // Validate days is a valid positive number
        if (!is_numeric($condition['value'])) {
            return false;
        }
        $daysAfter = (int) $condition['value'];
        if ($daysAfter < 0) {
            return false;
        }

        // Create target date by adding days to today
        $targetDate = now()->addDays($daysAfter)->toDateString();
        $today = now()->toDateString();

        // Return true if fieldDate is between today and target date (X days from now) (inclusive)
        return $fieldDate >= $today && $fieldDate <= $targetDate;
    }

    /**
     * @param array<string, mixed> $condition
     */
    private function checkLength(array $condition, string|int|float|bool|array|Stringable|null $fieldValue, string $operator = '==='): bool
    {
        if (!$fieldValue || !is_string($fieldValue)) {
            return false;
        }
        if (!isset($condition['value']) || !is_numeric($condition['value'])) {
            return false;
        }
        switch ($operator) {
            case '===':
                return strlen($fieldValue) === (int) $condition['value'];
            case '!==':
                return strlen($fieldValue) !== (int) $condition['value'];
            case '>':
                return strlen($fieldValue) > (int) $condition['value'];
            case '>=':
                return strlen($fieldValue) >= (int) $condition['value'];
            case '<':
                return strlen($fieldValue) < (int) $condition['value'];
            case '<=':
                return strlen($fieldValue) <= (int) $condition['value'];
        }

        return false;
    }

    /**
     * @param array<string, mixed> $condition
     */
    private function checkExistsInSubmissions(array $condition, string|int|float|bool|array|Stringable|null $fieldValue): bool
    {
        if (!$fieldValue || !isset($condition['property_meta']['id'])) {
            return false;
        }

        $formId = $this->formData['form']['id'] ?? null;
        if (!$formId) {
            return false;
        }

        $fieldId = $condition['property_meta']['id'];

        // Validate field ID format to prevent SQL injection
        // Field IDs should only contain alphanumeric characters, underscores, and hyphens
        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $fieldId)) {
            return false;
        }

        $dbConnection = DB::connection()->getDriverName();

        $query = FormSubmission::where('form_id', $formId)
            ->where('status', '!=', FormSubmission::STATUS_PARTIAL);

        // SQLite does not support row-level locking for this query path.
        if ($dbConnection !== 'sqlite') {
            $query->lockForUpdate();
        }

        if ($dbConnection === 'mysql') {
            // MySQL: Use fully parameterized JSON path query
            // JSON_EXTRACT with CONCAT for safe field ID handling
            if (is_array($fieldValue)) {
                // For array values (multi_select, matrix)
                $query->whereRaw(
                    "JSON_CONTAINS(JSON_EXTRACT(data, CONCAT('\$.\"', ?, '\"')), ?)",
                    [$fieldId, json_encode($fieldValue)]
                );
            } else {
                // For scalar values
                $query->whereRaw(
                    "JSON_UNQUOTE(JSON_EXTRACT(data, CONCAT('\$.\"', ?, '\"'))) = ?",
                    [$fieldId, $fieldValue]
                );
            }
        } elseif ($dbConnection === 'pgsql') {
            // PostgreSQL: Use parameterized queries with -> operator
            if (is_array($fieldValue)) {
                // For array values (multi_select, matrix)
                $query->whereRaw('data->? @> ?::jsonb', [
                    $fieldId,
                    json_encode($fieldValue)
                ]);
            } else {
                // For scalar values
                $query->whereRaw('data->? = ?::jsonb', [$fieldId, json_encode($fieldValue)]);
            }
        } elseif ($dbConnection === 'sqlite') {
            // SQLite JSON1: compare extracted JSON values from submissions.
            $jsonPath = '$."' . $fieldId . '"';

            if (is_array($fieldValue)) {
                $query->whereRaw('json_extract(data, ?) = json(?)', [
                    $jsonPath,
                    json_encode($fieldValue),
                ]);
            } else {
                $query->whereRaw('json_extract(data, ?) = ?', [$jsonPath, $fieldValue]);
            }
        } else {
            return false;
        }

        return $query->exists();
    }

    /**
     * @param array<string, mixed> $propertyCondition
     */
    private function textConditionMet(array $propertyCondition, string|int|float|bool|array|Stringable|null $value): bool
    {
        switch ($propertyCondition['operator']) {
            case 'equals':
                return $this->checkEquals($propertyCondition, $value);
            case 'does_not_equal':
                return !$this->checkEquals($propertyCondition, $value);
            case 'contains':
                return $this->checkContains($propertyCondition, $value);
            case 'does_not_contain':
                return !$this->checkContains($propertyCondition, $value);
            case 'starts_with':
                return $this->checkStartsWith($propertyCondition, $value);
            case 'ends_with':
                return $this->checkEndsWith($propertyCondition, $value);
            case 'is_empty':
                return $this->checkIsEmpty($value);
            case 'is_not_empty':
                return !$this->checkIsEmpty($value);
            case 'content_length_equals':
                return $this->checkLength($propertyCondition, $value, '===');
            case 'content_length_does_not_equal':
                return $this->checkLength($propertyCondition, $value, '!==');
            case 'content_length_greater_than':
                return $this->checkLength($propertyCondition, $value, '>');
            case 'content_length_greater_than_or_equal_to':
                return $this->checkLength($propertyCondition, $value, '>=');
            case 'content_length_less_than':
                return $this->checkLength($propertyCondition, $value, '<');
            case 'content_length_less_than_or_equal_to':
                return $this->checkLength($propertyCondition, $value, '<=');
            case 'matches_regex':
                if (! is_string($propertyCondition['value']) || ! is_string($value)) {
                    return false;
                }
                return FormRegex::matches($propertyCondition['value'], $value) ?? false;
            case 'does_not_match_regex':
                if (! is_string($propertyCondition['value']) || ! is_string($value)) {
                    return true;
                }
                $matches = FormRegex::matches($propertyCondition['value'], $value);

                return $matches === null ? false : ! $matches;
            case 'exists_in_submissions':
                return $this->checkExistsInSubmissions($propertyCondition, $value);
            case 'does_not_exist_in_submissions':
                return !$this->checkExistsInSubmissions($propertyCondition, $value);
        }

        return false;
    }

    /**
     * @param array<string, mixed> $propertyCondition
     */
    private function numberConditionMet(array $propertyCondition, string|int|float|bool|array|Stringable|null $value): bool
    {
        switch ($propertyCondition['operator']) {
            case 'equals':
                return $this->checkEquals($propertyCondition, $value);
            case 'does_not_equal':
                return !$this->checkEquals($propertyCondition, $value);
            case 'greater_than':
                return $this->checkGreaterThan($propertyCondition, $value);
            case 'less_than':
                return $this->checkLessThan($propertyCondition, $value);
            case 'greater_than_or_equal_to':
                return $this->checkGreaterThanEqual($propertyCondition, $value);
            case 'less_than_or_equal_to':
                return $this->checkLessThanEqual($propertyCondition, $value);
            case 'is_empty':
                return $this->checkIsEmpty($value);
            case 'is_not_empty':
                return !$this->checkIsEmpty($value);
            case 'content_length_equals':
                return $this->checkLength($propertyCondition, $value, '===');
            case 'content_length_does_not_equal':
                return $this->checkLength($propertyCondition, $value, '!==');
            case 'content_length_greater_than':
                return $this->checkLength($propertyCondition, $value, '>');
            case 'content_length_greater_than_or_equal_to':
                return $this->checkLength($propertyCondition, $value, '>=');
            case 'content_length_less_than':
                return $this->checkLength($propertyCondition, $value, '<');
            case 'content_length_less_than_or_equal_to':
                return $this->checkLength($propertyCondition, $value, '<=');
            case 'exists_in_submissions':
                return $this->checkExistsInSubmissions($propertyCondition, $value);
            case 'does_not_exist_in_submissions':
                return !$this->checkExistsInSubmissions($propertyCondition, $value);
        }

        return false;
    }

    /**
     * @param array<string, mixed> $propertyCondition
     */
    private function checkboxConditionMet(array $propertyCondition, string|int|float|bool|array|Stringable|null $value): bool
    {
        // Treat null or missing values as false
        $value ??= false;

        switch ($propertyCondition['operator']) {
            case 'is_checked':
                return $value === true;
            case 'is_not_checked':
                return $value === false;
                // Legacy operators
            case 'equals':
                return $value === true;
            case 'does_not_equal':
                return $value === false;
        }

        return false;
    }

    /**
     * @param array<string, mixed> $propertyCondition
     */
    private function selectConditionMet(array $propertyCondition, string|int|float|bool|array|Stringable|null $value): bool
    {
        switch ($propertyCondition['operator']) {
            case 'equals':
                return $this->checkEquals($propertyCondition, $value);
            case 'does_not_equal':
                return !$this->checkEquals($propertyCondition, $value);
            case 'is_empty':
                return $this->checkIsEmpty($value);
            case 'is_not_empty':
                return !$this->checkIsEmpty($value);
            case 'exists_in_submissions':
                return $this->checkExistsInSubmissions($propertyCondition, $value);
            case 'does_not_exist_in_submissions':
                return !$this->checkExistsInSubmissions($propertyCondition, $value);
        }

        return false;
    }

    /**
     * @param array<string, mixed> $propertyCondition
     */
    private function dateConditionMet(array $propertyCondition, string|int|float|bool|array|Stringable|null $value): bool
    {
        if (in_array($propertyCondition['operator'], ['equals', 'before', 'after', 'on_or_before', 'on_or_after'], true)) {
            $meta = $propertyCondition['property_meta'];
            $withTime = $this->form?->dateFieldIncludesTime($meta['id'] ?? '') ?? (bool) ($meta['with_time'] ?? true);
            $left = FormDateValue::comparisonValue($value, $withTime);
            $right = FormDateValue::comparisonValue($propertyCondition['value'] ?? null, $withTime);
            if ($left === null || $right === null) {
                return false;
            }

            return match ($propertyCondition['operator']) {
                'equals' => $left === $right,
                'before' => $left < $right,
                'after' => $left > $right,
                'on_or_before' => $left <= $right,
                'on_or_after' => $left >= $right,
            };
        }
        switch ($propertyCondition['operator']) {
            case 'at_least_x_days_ago':
                return $this->checkAtLeastXDaysAgo($propertyCondition, $value);
            case 'at_least_x_days_from_now':
                return $this->checkAtLeastXDaysFromNow($propertyCondition, $value);
            case 'within_past_x_days':
                return $this->checkWithinPastXDays($propertyCondition, $value);
            case 'within_next_x_days':
                return $this->checkWithinNextXDays($propertyCondition, $value);
            case 'is_empty':
                return $this->checkIsEmpty($value);
            case 'past_week':
                return $this->checkPastWeek($value);
            case 'past_month':
                return $this->checkPastMonth($value);
            case 'past_year':
                return $this->checkPastYear($value);
            case 'next_week':
                return $this->checkNextWeek($value);
            case 'next_month':
                return $this->checkNextMonth($value);
            case 'next_year':
                return $this->checkNextYear($value);
            case 'exists_in_submissions':
                return $this->checkExistsInSubmissions($propertyCondition, $value);
            case 'does_not_exist_in_submissions':
                return !$this->checkExistsInSubmissions($propertyCondition, $value);
        }

        return false;
    }

    /**
     * @param array<string, mixed> $propertyCondition
     */
    private function multiSelectConditionMet(array $propertyCondition, string|int|float|bool|array|Stringable|null $value): bool
    {
        switch ($propertyCondition['operator']) {
            case 'contains':
                return $this->checkListContains($propertyCondition, $value);
            case 'does_not_contain':
                return !$this->checkListContains($propertyCondition, $value);
            case 'is_empty':
                return $this->checkIsEmpty($value);
            case 'is_not_empty':
                return !$this->checkIsEmpty($value);
            case 'exists_in_submissions':
                return $this->checkExistsInSubmissions($propertyCondition, $value);
            case 'does_not_exist_in_submissions':
                return !$this->checkExistsInSubmissions($propertyCondition, $value);
        }

        return false;
    }

    /**
     * @param array<string, mixed> $propertyCondition
     */
    private function filesConditionMet(array $propertyCondition, string|int|float|bool|array|Stringable|null $value): bool
    {
        switch ($propertyCondition['operator']) {
            case 'is_empty':
                return $this->checkIsEmpty($value);
            case 'is_not_empty':
                return !$this->checkIsEmpty($value);
        }

        return false;
    }

    /**
     * @param array<string, mixed> $propertyCondition
     */
    private function matrixConditionMet(array $propertyCondition, string|int|float|bool|array|Stringable|null $value): bool
    {
        switch ($propertyCondition['operator']) {
            case 'equals':
                return $this->checkMatrixEquals($propertyCondition, $value);
            case 'does_not_equal':
                return !$this->checkMatrixEquals($propertyCondition, $value);
            case 'contains':
                return $this->checkMatrixContains($propertyCondition, $value);
            case 'does_not_contain':
                return !$this->checkMatrixContains($propertyCondition, $value);
            case 'exists_in_submissions':
                return $this->checkExistsInSubmissions($propertyCondition, $value);
            case 'does_not_exist_in_submissions':
                return !$this->checkExistsInSubmissions($propertyCondition, $value);
        }

        return false;
    }

    /**
     * @param array<string, mixed> $propertyCondition
     */
    private function paymentConditionMet(array $propertyCondition, string|int|float|bool|array|Stringable|null $value): bool
    {
        switch ($propertyCondition['operator']) {
            case 'paid':
                return $this->checkPaid($value);
            case 'not_paid':
                return !$this->checkPaid($value);
        }

        return false;
    }

    private function checkPaid(string|int|float|bool|array|Stringable|null $value): bool
    {
        return ($value) ? str_starts_with($value, 'pi_') : false;
    }
}
