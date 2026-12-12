<?php

namespace App\Http\Resources;

use App\Service\Storage\FilenameUrlEncoder;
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

    private function storesScalar(array $field): bool
    {
        return match ($field['type'] ?? null) {
            'text', 'rich_text', 'number', 'rating', 'scale', 'slider', 'checkbox',
            'email', 'phone_number', 'signature', 'barcode', 'select' => true,
            'date' => empty($field['date_range']),
            'url' => empty($field['file_upload']),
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
        $removedUploads = $removed->where('type', 'files')->keyBy('id');
        $removedSignatures = $removed->where('type', 'signature')->keyBy('id');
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

            // Only recover an older upload list when the current field cannot
            // produce a list itself. Multi-select and other lists remain ambiguous.
            if (is_array($value) && $removedUploads->has($fieldId) && $this->storesScalar($field)) {
                $type = 'files';
            } elseif ($removedSignatures->has($fieldId)
                && empty($field['use_simple_text_input'])
                && in_array($type, ['number', 'rating', 'scale', 'slider', 'checkbox', 'date', 'email', 'phone_number', 'url', 'multi_select', 'matrix'], true)
                && is_string($value)
                && preg_match('/^sign_[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\.png$/iD', $value)) {
                // A stored signature filename cannot be a valid answer of the replacement type.
                $type = 'signature';
            }

            // Files and signatures → signed URLs array
            if (in_array($type, ['files', 'signature'], true) && !empty($value)) {
                $fileItems = is_array($value) ? $value : [$value];
                $mapped = collect($fileItems)
                    ->filter(fn ($file) => !is_null($file) && $file !== '')
                    ->map(function ($file) {
                        $file = (string) $file;
                        if (FilenameUrlEncoder::isEncoded($file)) {
                            $file = FilenameUrlEncoder::decode($file);
                        }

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
