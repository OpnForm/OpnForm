<?php

namespace App\Rules;

use App\Service\Forms\SubmissionUploadFields;
use App\Service\Storage\FileUploadPathService;
use App\Models\Forms\Form;
use App\Service\Storage\StorageFileNameParser;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Storage;

class StorageFile implements ValidationRule
{
    public string $error = 'Invalid file.';

    public function __construct(
        public int $maxSize,
        public array $fileTypes = [],
        public ?Form $form = null,
        public ?array $field = null,
        private readonly ?Closure $editedAnswers = null,
    ) {
        $this->fileTypes = array_values(array_filter(array_map(
            fn ($type): string => strtolower(ltrim(trim($type), '.')),
            $fileTypes
        )));
    }

    /**
     * File can have 2 formats:
     * - file-name_{uuid}.{ext}
     * - {uuid}
     *
     * @param  string  $attribute
     * @param  mixed  $value
     */
    public function passes($attribute, $value): bool
    {
        if (!is_string($value)) {
            return false;
        }

        // URLs may retain signed uploads or copy the field's configured prefill.
        if (filter_var($value, FILTER_VALIDATE_URL) !== false) {
            return $this->form !== null
                && (FileUploadPathService::resolveSubmissionFileUrl($value, $this->form->id) !== null
                    || FileUploadPathService::resolvePrefilledAssetUrl($value, $this->field) !== null);
        }
        $fileNameParser = StorageFileNameParser::parse($value);

        $storedName = $fileNameParser->getMovedFileName();
        if ($this->form && $this->field && $this->editedAnswers && $storedName !== $value) {
            $names = once(fn (): array => app(SubmissionUploadFields::class)->retainedNames($this->form, ($this->editedAnswers)(), $this->field['id']));
            if (isset($names[$value])) {
                return true;
            }
        }

        // A null name resolves to the submissions directory, not an upload.
        if ($this->form && $storedName && Storage::exists(FileUploadPathService::getFileUploadPath($this->form->id, $storedName))) {
            return true;
        }

        if (! $uuid = $fileNameParser->uuid) {
            return false;
        }

        $filePath = FileUploadPathService::getTmpFileUploadPath($uuid);
        if (! Storage::exists($filePath)) {
            return false;
        }

        if (Storage::size($filePath) > $this->maxSize) {
            $this->error = 'File is too large.';

            return false;
        }

        if (count($this->fileTypes) > 0) {
            $this->error = 'Incorrect file type. Allowed only: ' . implode(',', $this->fileTypes);
            return collect($this->fileTypes)->map(function ($type): string {
                return strtolower($type);
            })->contains(strtolower($fileNameParser->extension));
        }

        return true;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!$this->passes($attribute, $value)) {
            $fail($this->message());
        }
    }

    public function message(): string
    {
        return $this->error;
    }
}
