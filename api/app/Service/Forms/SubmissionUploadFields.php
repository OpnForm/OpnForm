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
            if (is_string($file) && FilenameUrlEncoder::decodeIfEncoded($file) === $name) {
                return Storage::exists(FileUploadPathService::getFileUploadPath($form->id, $name));
            }
        }
        return false;
    }

    public function looksLikeStoredUpload(Form $form, mixed $value, bool $urlUpload = false): bool
    {
        $items = is_array($value) ? $value : [$value];
        if (!array_is_list($items)) {
            return false;
        }
        foreach ($items as $item) {
            if (!is_string($item) || is_numeric($item)) {
                return false;
            }
            $item = rawurldecode($item);
            if (!FileUploadPathService::isValidFileName($item) || str_contains($item, ':')) {
                return false;
            }
            $item = FilenameUrlEncoder::decodeIfEncoded($item);
            $uuid = StorageFileNameParser::parse($item)->uuid;
            // Legacy names can predate both the UUID suffix and the filename
            // sanitizer. Check unusual names against this form's storage.
            if ($uuid && !str_contains($item, '@')) {
                continue;
            }
            // Enabling upload mode keeps old URL answers, including bare domains.
            // Only a stored file can disambiguate a scalar name without a UUID.
            $verify = ($urlUpload && is_string($value))
                || pathinfo($item, PATHINFO_EXTENSION) === ''
                || !FilenameUrlEncoder::isPlausibleFilename($item);
            if ($verify && !Storage::exists(FileUploadPathService::getFileUploadPath($form->id, $item))) {
                return false;
            }
        }
        return true;
    }

    /** Resolve the type once for both presentation and ownership tracking. */
    public function resolve(Form $form, array $data): array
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
                ? $removedFileLists->has($fieldId) && $this->canBeUploadList($form, $field, $value)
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
        $options = $field[$field['type']]['options'] ?? $field['options'] ?? [];
        return empty($field['allow_creation']) && $options
            && (bool) array_diff($values, array_column($options, 'name'));
    }

    private function canBeUploadList(Form $form, array $field, array $value): bool
    {
        if (!array_is_list($value) || !$value || !collect($value)->every(fn ($item) => is_string($item))) {
            return false;
        }

        // Preserve the active answer whenever the two storage formats overlap.
        return match ($field['type'] ?? null) {
            'multi_select' => $this->excludesChoices($field, $value)
                && $this->looksLikeStoredUpload($form, $value),
            'date' => empty($field['date_range']) || count($value) < 2
                || strtotime($value[0]) === false || strtotime($value[1]) === false,
            'matrix' => (bool) array_diff(array_keys($value), $field['rows'] ?? [])
                || (bool) array_diff($value, $field['columns'] ?? []),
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
            'email' => !str_contains($value, '@'),
            'select' => $this->excludesChoices($field, [$value]),
            'number', 'rating', 'scale', 'slider', 'checkbox', 'matrix', 'multi_select', 'payment' => true,
            'date' => !empty($field['date_range']) || strtotime($value) === false,
            'url' => !empty($field['file_upload']) || !(new \App\Rules\ValidUrl())->passes('url', $value)
                || StorageFileNameParser::parse(FilenameUrlEncoder::decodeIfEncoded($value))->uuid !== null,
            'phone_number' => empty($field['use_simple_text_input']) && !(new \App\Rules\ValidPhoneInputRule())->passes('phone_number', $value),
            default => false,
        };
        return $incompatible && $this->looksLikeStoredUpload($form, $value);
    }
}
