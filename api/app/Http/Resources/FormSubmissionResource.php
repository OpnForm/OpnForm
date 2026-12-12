<?php

namespace App\Http\Resources;

use App\Service\Storage\FilenameUrlEncoder;
use App\Service\Storage\StorageFileNameParser;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;
use Stevebauman\Purify\Facades\Purify;
use App\Service\Forms\SubmissionUrlService;

/**
 * @property array $data
 */
class FormSubmissionResource extends JsonResource
{
    public bool $publiclyAccessed = false;

    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        // Single-pass transform: files/signatures → signed URLs, rich_text → purified HTML
        $this->transformDataByFieldTypes();

        if (!$this->publiclyAccessed) {
            $this->addExtraData();
        }

        $privateData = [
            'form_id' => $this->form_id,
            'id' => $this->id,
            'submission_id' => SubmissionUrlService::getSubmissionIdentifier($this->resource),
        ];

        $attribution = ($this->meta ?? [])['attribution'] ?? null;
        if (is_array($attribution) && !empty($attribution)) {
            $privateData['meta'] = ['attribution' => $attribution];
        }

        return array_merge([
            'data' => $this->data,
            'completion_time' => $this->completion_time,
        ], ($this->publiclyAccessed) ? [] : $privateData);
    }

    public function publiclyAccessed($publiclyAccessed = true)
    {
        $this->publiclyAccessed = $publiclyAccessed;
        return $this;
    }

    private function addExtraData()
    {
        $extraData = [
            'status' => $this->status,
            'created_at' => $this->created_at->toDateTimeString(),
            'id' => $this->id,
            'submission_id' => SubmissionUrlService::getSubmissionIdentifier($this->resource)
        ];
        if ($this->form->enable_ip_tracking && $this->form->workspace->hasFeature('enable_ip_tracking') && !empty($this->meta)) {
            $extraData['ip_address'] = $this->meta['ip_address'] ?? null;
        }

        $this->data = array_replace($this->data, $extraData);
    }

    private function excludesChoices(array $field, array $values): bool
    {
        $options = $field[$field['type']]['options'] ?? $field['options'] ?? [];
        return empty($field['allow_creation']) && $options
            && (bool) array_diff($values, array_column($options, 'name'));
    }

    private function canBeUploadList(array $field, array $value): bool
    {
        if (!array_is_list($value) || !$value || !collect($value)->every(fn ($item) => is_string($item))) {
            return false;
        }

        // Preserve the active answer whenever the two storage formats overlap.
        return match ($field['type'] ?? null) {
            'multi_select' => $this->excludesChoices($field, $value)
                && StorageFileNameParser::looksLikeStoredUpload($value),
            'date' => empty($field['date_range']) || count($value) < 2
                || strtotime($value[0]) === false || strtotime($value[1]) === false,
            'matrix' => (bool) array_diff(array_keys($value), $field['rows'] ?? [])
                || (bool) array_diff($value, $field['columns'] ?? []),
            // Both file inputs and URL inputs in upload mode store file names.
            default => true,
        };
    }

    private function canBeHistoricalUpload(array $field, mixed $value): bool
    {
        if (!is_string($value) || !StorageFileNameParser::looksLikeStoredUpload($value)) {
            return false;
        }

        // Older files may not have a UUID suffix. A plain name is sufficient
        // when the active field cannot accept it (unlike a bare domain).
        return match ($field['type'] ?? null) {
            'select' => $this->excludesChoices($field, [$value]),
            'number', 'rating', 'scale', 'slider', 'checkbox', 'email', 'matrix', 'multi_select', 'payment' => true,
            'date' => !empty($field['date_range']) || strtotime($value) === false,
            'url' => !empty($field['file_upload']) || !(new \App\Rules\ValidUrl())->passes('url', $value)
                || StorageFileNameParser::parse(FilenameUrlEncoder::decodeIfEncoded($value))->uuid !== null,
            'phone_number' => empty($field['use_simple_text_input']) && !(new \App\Rules\ValidPhoneInputRule())->passes('phone_number', $value),
            default => false,
        };
    }

    /**
     * Transform data based on field types in a single pass.
     */
    private function transformDataByFieldTypes(): void
    {
        $data = $this->data;
        // A field may be re-added with a new type. Transform each ID once, preferring its active definition.
        $removed = collect($this->form->removed_properties);
        $removedSignatures = $removed->where('type', 'signature')->keyBy('id');
        $removedFileLists = $removed->filter(fn ($field) => ($field['type'] ?? null) === 'files'
            || (($field['type'] ?? null) === 'url' && !empty($field['file_upload'])))->keyBy('id');
        $removedAnswers = $removed->whereNotIn('type', ['files', 'signature'])->keyBy('id');
        $formFields = $removed->concat($this->form->properties ?? [])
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
                ? $removedFileLists->has($fieldId) && $this->canBeUploadList($field, $value)
                : ($removedSignatures->has($fieldId) || $removedFileLists->has($fieldId)) && $this->canBeHistoricalUpload($field, $value);
            if ($isUrlUpload || $historicalUpload) {
                $type = 'files';
            }

            // Files and signatures → signed URLs array
            if (in_array($type, ['files', 'signature'], true) && !empty($value)) {
                // An active file field can also replace a former non-file answer.
                if (($isUrlUpload || $removedAnswers->has($fieldId)) && !StorageFileNameParser::looksLikeStoredUpload($value)) {
                    continue;
                }
                $fileItems = is_array($value) ? $value : [$value];
                $mapped = collect($fileItems)
                    ->filter(fn ($file) => !is_null($file) && $file !== '')
                    ->map(function ($file) {
                        $file = FilenameUrlEncoder::decodeIfEncoded((string) $file);

                        // Use base64url encoding to avoid URL encoding issues with special characters
                        // See: https://github.com/OpnForm/OpnForm/issues/1024
                        $encodedFilename = FilenameUrlEncoder::encode($file);

                        return [
                            'file_url' => URL::publicSignedRoute(
                                'open.forms.submissions.file',
                                [$this->form_id, $encodedFilename],
                                now()->addMinutes(10)
                            ),
                            'file_name' => $file,
                        ];
                    });
                $data[$fieldId] = $mapped;
                continue;
            }

            // Rich text → purified
            if ($type === 'rich_text' && is_string($value) && $value !== '') {
                $data[$fieldId] = Purify::clean($value);
            }
        }

        $this->data = $data;
    }
}
