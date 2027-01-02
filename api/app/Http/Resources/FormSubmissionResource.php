<?php

namespace App\Http\Resources;

use App\Models\Forms\Form;
use App\Models\Forms\FormSubmission;
use App\Service\Storage\FilenameUrlEncoder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;
use Stevebauman\Purify\Facades\Purify;
use App\Service\Forms\SubmissionUrlService;

/**
 * @mixin \App\Models\Forms\FormSubmission
 */
class FormSubmissionResource extends JsonResource
{
    public bool $preserveKeys = true;
    public bool $publiclyAccessed = false;

    private ?array $fieldsToTransform = null;

    public static function forPage(Form $form, LengthAwarePaginator $page): AnonymousResourceCollection
    {
        $fields = self::fieldsToTransform($form);
        $page->through(function (FormSubmission $submission) use ($form, $fields): self {
            $resource = new self($submission->setRelation('form', $form));
            $resource->fieldsToTransform = $fields;

            return $resource;
        });

        return self::collection($page);
    }

    private static function fieldsToTransform(Form $form): array
    {
        return collect($form->properties)
            ->concat($form->removed_properties)
            ->whereInStrict('type', ['files', 'signature', 'rich_text'])
            ->all();
    }

    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     */
    public function toArray($request): array
    {
        // Single-pass transform: files/signatures → signed URLs, rich_text → purified HTML
        $data = $this->transformDataByFieldTypes();

        if (!$this->publiclyAccessed) {
            $data = array_replace($data, $this->extraData());
        } else {
            $data = array_diff_key($data, array_flip($this->form->internalFieldIds()));
        }

        $privateData = [
            'form_id' => $this->form_id,
            'id' => $this->id,
            'submission_id' => SubmissionUrlService::getSubmissionIdentifier($this->resource),
        ];

        $attribution = ($this->meta ?? [])['attribution'] ?? null;
        if (is_array($attribution) && $attribution !== []) {
            $privateData['meta'] = ['attribution' => $attribution];
        }

        return array_merge([
            'data' => $data,
            'completion_time' => $this->completion_time,
        ], ($this->publiclyAccessed) ? [] : $privateData);
    }

    public function publiclyAccessed($publiclyAccessed = true): static
    {
        $this->publiclyAccessed = $publiclyAccessed;
        return $this;
    }

    private function extraData(): array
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

        return $extraData;
    }

    /**
     * Transform data based on field types in a single pass.
     */
    private function transformDataByFieldTypes(): array
    {
        $data = $this->data;
        $formFields = $this->fieldsToTransform ?? self::fieldsToTransform($this->form);

        foreach ($formFields as $field) {
            $fieldId = $field['id'] ?? null;
            $type = $field['type'] ?? null;
            if ($fieldId === null || $fieldId === '' || !array_key_exists($fieldId, $data)) {
                continue;
            }

            $value = $data[$fieldId];

            // Files and signatures → signed URLs array
            if (in_array($type, ['files', 'signature'], true) && !empty($value)) {
                $fileItems = is_array($value) ? $value : [$value];
                $mapped = collect($fileItems)
                    ->filter(fn ($file): bool => $file !== null && $file !== '')
                    ->map(function ($file): array {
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

        return $data;
    }
}
