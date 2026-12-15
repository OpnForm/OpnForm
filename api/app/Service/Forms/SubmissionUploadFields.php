<?php

namespace App\Service\Forms;

use App\Models\Forms\Form;
use App\Models\Forms\FormSubmission;
use App\Service\Storage\FilenameUrlEncoder;
use App\Service\Storage\FileUploadPathService;
use App\Service\Storage\StorageFileNameParser;
use Illuminate\Support\Facades\Storage;

final class SubmissionUploadFields
{
    // A previous upload may contain empty slots. Keep every other value
    // for validation and never flatten a structured answer into file names.
    public static function items(mixed $value): array
    {
        $items = is_array($value) ? $value : [$value];
        if (!array_is_list($items)) {
            return $items;
        }
        return array_values(array_filter($items, static fn ($item): bool => $item !== null && $item !== ''));
    }

    // Older names may have no UUID or predate the current filename sanitizer.
    // They can only be retained on the same field of the explicitly edited row.
    public function retainedNames(Form $form, array $data, string $fieldId): array
    {
        if (!isset($data[$fieldId])) {
            return [];
        }
        [$types, $uploads] = $this->resolveWithUploads($form, [$fieldId => $data[$fieldId]]);
        if (($types[$fieldId] ?? null) !== 'files') {
            return [];
        }

        $names = [];
        foreach ($uploads[$fieldId] as $file) {
            $name = SubmissionFilePathService::storedName($form, $file);
            if (Storage::exists(FileUploadPathService::getFileUploadPath($form->id, $name))) {
                $names[$name] = true;
            }
        }
        return $names;
    }

    private function looksLikeStoredUpload(Form $form, mixed $value, bool $verifyScalar = false): bool
    {
        $items = self::items($value);
        if (!$items || !array_is_list($items)) {
            return false;
        }
        foreach ($items as $item) {
            if (!is_string($item)) {
                return false;
            }
            $item = SubmissionFilePathService::storedName($form, $item);
            if (!SubmissionFilePathService::validKey($item)) {
                return false;
            }
            // A URL field in either mode can have held a bare domain, even one containing a UUID.
            if ($verifyScalar && is_string($value)) {
                return Storage::exists(FileUploadPathService::getFileUploadPath($form->id, $item));
            }
            $uuid = StorageFileNameParser::parse($item)->uuid;
            // Legacy names can predate both the UUID suffix and the filename
            // sanitizer. Check unusual names against this form's storage.
            $standardName = FilenameUrlEncoder::isPlausibleFilename($item);
            if ($uuid && $standardName) {
                continue;
            }
            $verify = is_numeric($item)
                || pathinfo($item, PATHINFO_EXTENSION) === ''
                || !$standardName;
            if ($verify && !Storage::exists(FileUploadPathService::getFileUploadPath($form->id, $item))) {
                return false;
            }
        }
        return true;
    }

    /** Resolve the type once for both presentation and ownership tracking. */
    public function resolve(Form $form, array $data, bool $partial = false): array
    {
        return $this->resolveWithUploads($form, $data, $partial)[0];
    }

    /** Return the field types and the original references eligible for signing and tracking. */
    public function resolveWithUploads(Form $form, array $data, bool $partial = false, FormSubmission|int|null $submission = null): array
    {
        $types = [];
        $uploads = [];
        // A field may be re-added with a new type. Transform each ID once, preferring its active definition.
        $removed = collect($form->removed_properties);
        $removedSignatures = $removed->where('type', 'signature')->keyBy('id');
        $removedUrls = $removed->where('type', 'url')->keyBy('id');
        $removedFileLists = $removed->filter(fn ($field): bool => ($field['type'] ?? null) === 'files'
            || (($field['type'] ?? null) === 'url' && !empty($field['file_upload'])))->keyBy('id');
        $removedAnswers = $removed->whereNotIn('type', ['files', 'signature'])->keyBy('id');
        $formFields = $removed->concat($form->properties ?? [])
            ->reject(fn ($field): bool => str_starts_with($field['type'] ?? '', 'nf-'))
            ->keyBy('id');

        foreach ($formFields as $field) {
            $fieldId = $field['id'] ?? null;
            $type = $field['type'] ?? null;
            if ($fieldId === null || $fieldId === '' || !array_key_exists($fieldId, $data)) {
                continue;
            }

            $value = $data[$fieldId];

            // A signature is scalar. Older definitions may identify a choice
            // list, but a direct type change can also leave a registered upload.
            $needsOwner = $type === 'signature' && is_array($value)
                && $removedAnswers->has($fieldId) && !$removedFileLists->has($fieldId);

            // Partial submissions can store a single file as a scalar, just like a signature.
            $isUrlUpload = $type === 'url' && !empty($field['file_upload']);
            $historicalUpload = is_array($value)
                ? $removedFileLists->has($fieldId) && $this->canBeUploadList($field, $value, $partial)
                : ($removedSignatures->has($fieldId) || $removedFileLists->has($fieldId)) && $this->canBeHistoricalUpload($form, $field, $value);
            if ($isUrlUpload || $historicalUpload) {
                $type = 'files';
            }

            if (in_array($type, ['files', 'signature'], true)) {
                $items = self::items($value);
                // A missing legacy file must not hide a different, available attachment.
                // Keep structured answers and ambiguous choice lists intact.
                if (is_array($value) && array_is_list($items) && $type === 'files'
                    && !array_filter($items, fn ($item): bool => !is_string($item))) {
                    $items = array_values(array_filter($items, fn ($item): bool => $this->looksLikeStoredUpload($form, $item)));
                } elseif ($needsOwner || !$this->looksLikeStoredUpload($form, $value, $isUrlUpload || $removedUrls->has($fieldId))) {
                    // After a direct change to signature there may be no old
                    // field definition. Only recover mixed lists from this row's registry.
                    if (!$submission || $type !== 'signature' || !is_array($value) || !array_is_list($items)) {
                        continue;
                    }
                    // Integration events carry the row ID, but only their
                    // original answers may be rendered, including on retry.
                    if (is_int($submission)) {
                        $submission = $form->submissions()->select('id')->find($submission);
                        if (!$submission) {
                            continue;
                        }
                    }
                    $owned ??= $submission->storedFiles()->pluck('path')->flip();
                    $items = array_values(array_filter($items, function ($item) use ($form, $owned): bool {
                        if (!is_string($item) || !$this->looksLikeStoredUpload($form, $item)) {
                            return false;
                        }
                        $name = SubmissionFilePathService::storedName($form, $item);
                        return $owned->has(FileUploadPathService::getFileUploadPath($form->id, $name));
                    }));
                }
                if (!$items) {
                    continue;
                }
                $uploads[$fieldId] = $items;
            }
            $types[$fieldId] = $type;
        }
        return [$types, $uploads];
    }

    private function excludesChoices(array $field, array $values, bool $partial = false): bool
    {
        if ($field['type'] === 'multi_select') {
            $count = count($values);
            $max = $field['max_selection'] ?? 0;
            if ((!$partial && $count < ($field['min_selection'] ?? 0)) || ($max > 0 && $count > $max)) {
                return true;
            }
        }
        $options = $field[$field['type']]['options'] ?? $field['options'] ?? [];
        return empty($field['allow_creation'])
            && (bool) array_diff($values, array_column($options, 'name'));
    }

    private function canBeUploadList(array $field, array $value, bool $partial): bool
    {
        // A matrix may have numeric row labels. Preserve keys before dropping empty cells.
        if (!array_is_list($value)) {
            return false;
        }
        $items = self::items($value);
        if (!$items || !collect($items)->every(fn ($item): bool => is_string($item))) {
            return false;
        }

        // Preserve the active answer whenever the two storage formats overlap.
        return match ($field['type'] ?? null) {
            'multi_select' => $this->excludesChoices($field, $items, $partial),
            // Validate the stored format, not time-relative restrictions that
            // may have changed since the respondent selected the dates.
            'date' => empty($field['date_range']) || validator(['range' => $value], [
                'range' => 'array|min:2',
                'range.*' => 'date',
                'range.0' => 'before_or_equal:range.1',
            ])->fails(),
            'matrix' => !is_array($field['rows'] ?? null) || !is_array($field['columns'] ?? null)
                || !collect($field['rows'])->every(fn ($row): bool => is_string($row) || is_int($row))
                || (bool) array_diff(array_keys($value), $field['rows'])
                || validator(['answer' => $value], ['answer' => [new \App\Rules\MatrixValidationRule(
                    $field,
                    // A historical answer cannot be classified using today's
                    // date or current form logic. Only unconditional rows are mandatory.
                    !$partial && !empty($field['required']) && empty($field['hidden'])
                        && !array_intersect(['make-it-optional', 'hide-block'], (array) ($field['logic']['actions'] ?? []))
                )]])->fails(),
            // Both file inputs and URL inputs in upload mode store file names.
            default => true,
        };
    }

    private function canBeHistoricalUpload(Form $form, array $field, mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }

        // Older files may not have a UUID suffix. A plain name is sufficient
        // when the active field cannot accept it (unlike a bare domain).
        $incompatible = match ($field['type'] ?? null) {
            'text' => match (true) {
                !empty($field['generates_uuid']) => !\Illuminate\Support\Str::isUuid($value),
                !empty($field['generates_auto_increment_id']) => !is_numeric($value),
                !empty($field['input_mask']) => validator(
                    ['value' => $value],
                    ['value' => [new \App\Rules\InputMaskRule($field['input_mask'])]]
                )->fails(),
                default => false,
            },
            'email' => !filter_var($value, FILTER_VALIDATE_EMAIL),
            'select' => $this->excludesChoices($field, [$value]),
            'number', 'rating', 'scale', 'slider' => !is_numeric($value),
            'checkbox' => !in_array($value, ['0', '1'], true),
            'matrix', 'multi_select', 'payment' => true,
            'date' => !empty($field['date_range']) || validator(['value' => $value], ['value' => 'date'])->fails(),
            'url' => !empty($field['file_upload']) || !(new \App\Rules\ValidUrl())->passes('url', $value)
                || StorageFileNameParser::parse(FilenameUrlEncoder::decodeIfEncoded($value))->uuid !== null,
            'phone_number' => empty($field['use_simple_text_input']) && !(new \App\Rules\ValidPhoneInputRule())->passes('phone_number', $value),
            default => false,
        };
        // A domain with a UUID can still be a valid answer to the new URL field.
        return $incompatible && $this->looksLikeStoredUpload($form, $value, $field['type'] === 'url');
    }
}
