<?php

namespace App\Service\Forms;

use App\Models\Forms\Form;
use App\Service\Storage\FilenameUrlEncoder;
use App\Service\Storage\FileUploadPathService;
use App\Service\Storage\StorageFileNameParser;
use Illuminate\Support\Facades\Storage;

final class SubmissionUploadFields
{
    // Older names may have no UUID or predate the current filename sanitizer.
    // They can only be retained on the same field of the explicitly edited row.
    public function canRetainFile(Form $form, array $data, string $fieldId, string $name): bool
    {
        if (!isset($data[$fieldId]) || !FileUploadPathService::isValidFileName($name)
            || ($this->resolve($form, [$fieldId => $data[$fieldId]])[$fieldId] ?? null) !== 'files') {
            return false;
        }

        foreach ((array) $data[$fieldId] as $file) {
            if (is_string($file) && $this->storedName($form, $file) === $name) {
                return Storage::exists(FileUploadPathService::getFileUploadPath($form->id, $name));
            }
        }
        return false;
    }

    public function storedName(Form $form, string $name): string
    {
        $decoded = rawurldecode($name);
        if (!mb_check_encoding($decoded, 'UTF-8')) {
            return $name;
        }
        $decoded = FilenameUrlEncoder::decodeIfEncoded($decoded);
        // Historical keys may be literal, URL-escaped, or form-encoded.
        // Prefer an existing literal key, including a literal plus sign.
        if ($decoded !== $name || str_contains($name, '+')) {
            $exists = fn (string $key) => FileUploadPathService::isValidFileName($key)
                && Storage::exists(FileUploadPathService::getFileUploadPath($form->id, $key));
            if ($exists($name)) {
                return $name;
            }
            if (str_contains($name, '+') && ($decoded === $name || !$exists($decoded))) {
                $formDecoded = urldecode($name);
                if ($exists($formDecoded)) {
                    return $formDecoded;
                }
            }
        }

        return $decoded;
    }

    public function looksLikeStoredUpload(Form $form, mixed $value, bool $urlUpload = false): bool
    {
        $items = is_array($value) ? $value : [$value];
        if (!array_is_list($items)) {
            return false;
        }
        foreach ($items as $item) {
            if (!is_string($item)) {
                return false;
            }
            $item = $this->storedName($form, $item);
            if (!FileUploadPathService::isValidFileName($item)) {
                return false;
            }
            $uuid = StorageFileNameParser::parse($item)->uuid;
            // Legacy names can predate both the UUID suffix and the filename
            // sanitizer. Check unusual names against this form's storage.
            $standardName = FilenameUrlEncoder::isPlausibleFilename($item);
            if ($uuid && $standardName) {
                continue;
            }
            // Enabling upload mode keeps old URL answers, including bare domains.
            // Only a stored file can disambiguate a scalar name without a UUID.
            $verify = is_numeric($item) || ($urlUpload && is_string($value))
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
        $types = [];
        // A field may be re-added with a new type. Transform each ID once, preferring its active definition.
        $removed = collect($form->removed_properties);
        $removedSignatures = $removed->where('type', 'signature')->keyBy('id');
        $removedFileLists = $removed->filter(fn ($field) => ($field['type'] ?? null) === 'files'
            || (($field['type'] ?? null) === 'url' && !empty($field['file_upload'])))->keyBy('id');
        $removedAnswers = $removed->whereNotIn('type', ['files', 'signature'])->keyBy('id');
        $formFields = $removed->concat($form->properties ?? [])
            ->reject(fn ($field) => str_starts_with($field['type'] ?? '', 'nf-'))
            ->keyBy('id');

        foreach ($formFields as $field) {
            $fieldId = $field['id'] ?? null;
            $type = $field['type'] ?? null;
            if ($fieldId === null || $fieldId === '' || !array_key_exists($fieldId, $data)) {
                continue;
            }

            $value = $data[$fieldId];

            // A signature stores a single name. A list from a previous choice
            // field is not an upload, even if an option looks like a filename.
            if ($type === 'signature' && is_array($value) && $removedAnswers->has($fieldId)
                && !$removedFileLists->has($fieldId)) {
                continue;
            }

            // Partial submissions can store a single file as a scalar, just like a signature.
            $isUrlUpload = $type === 'url' && !empty($field['file_upload']);
            $historicalUpload = is_array($value)
                ? $removedFileLists->has($fieldId) && $this->canBeUploadList($form, $field, $value, $data, $partial)
                : ($removedSignatures->has($fieldId) || $removedFileLists->has($fieldId)) && $this->canBeHistoricalUpload($form, $field, $value);
            if ($isUrlUpload || $historicalUpload) {
                $type = 'files';
            }

            if (in_array($type, ['files', 'signature'], true)
                && ($isUrlUpload || $removedAnswers->has($fieldId))
                && !$this->looksLikeStoredUpload($form, $value, $isUrlUpload)) {
                continue;
            }
            $types[$fieldId] = $type;
        }
        return $types;
    }

    private function excludesChoices(array $field, array $values): bool
    {
        if ($field['type'] === 'multi_select') {
            $count = count($values);
            $max = $field['max_selection'] ?? 0;
            if ($count < ($field['min_selection'] ?? 0) || ($max > 0 && $count > $max)) {
                return true;
            }
        }
        $options = $field[$field['type']]['options'] ?? $field['options'] ?? [];
        return empty($field['allow_creation'])
            && (bool) array_diff($values, array_column($options, 'name'));
    }

    private function canBeUploadList(Form $form, array $field, array $value, array $data, bool $partial): bool
    {
        if (!array_is_list($value) || !$value || !collect($value)->every(fn ($item) => is_string($item))) {
            return false;
        }

        // Preserve the active answer whenever the two storage formats overlap.
        return match ($field['type'] ?? null) {
            'multi_select' => $this->excludesChoices($field, $value)
                && $this->looksLikeStoredUpload($form, $value),
            // Validate the stored format, not time-relative restrictions that
            // may have changed since the respondent selected the dates.
            'date' => empty($field['date_range']) || validator(['range' => $value], [
                'range' => 'array|min:2',
                'range.*' => 'date',
                'range.0' => 'before_or_equal:range.1',
            ])->fails(),
            'matrix' => (bool) array_diff(array_keys($value), $field['rows'] ?? [])
                || (bool) array_diff($value, $field['columns'] ?? [])
                || (!$partial && array_diff($field['rows'] ?? [], array_keys($value))
                    && FormLogicPropertyResolver::isRequired($field, $data, $form)
                    && !FormLogicPropertyResolver::isHidden($field, $data, $form)),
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
        return $incompatible && $this->looksLikeStoredUpload($form, $value);
    }
}
