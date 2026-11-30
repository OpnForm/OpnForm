<?php

namespace App\Http\Requests;

use App\Models\Forms\Form;
use App\Rules\CustomFieldValidationRule;
use App\Rules\InputMaskRule;
use App\Rules\MatrixValidationRule;
use App\Rules\StorageFile;
use App\Rules\ValidHCaptcha;
use App\Rules\ValidPhoneInputRule;
use App\Rules\ValidReCaptcha;
use App\Rules\ValidUrl;
use App\Service\Forms\FormLogicPropertyResolver;
use App\Service\Forms\SubmissionAttribution;
use App\Support\PublicSiteLocale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Stevebauman\Purify\Facades\Purify;

class AnswerFormRequest extends FormRequest
{
    private const ABUSE_REPORT_SLUG = 'opnform-form-abuse-report-wnociq';
    private const ABUSE_REPORT_URL_FIELD = 'e6ffcbec-900b-4b28-90c1-a28075bd4caf';
    private const ABUSE_REPORT_ATTRIBUTES = [
        self::ABUSE_REPORT_URL_FIELD => 'link',
        '713ef187-4716-4749-ba29-53d0ace8cd05' => 'email',
        'fb7bf593-f959-4690-ae08-bdbf384d51b9' => 'description',
        'c8ba4e9e-aedc-48d2-bf18-9f09c7f8955f' => 'reason',
        '2e4c2e0c-bf09-4794-9eec-e20e2d788515' => 'attachment',
        '51e2194b-c9ed-426b-b5c1-a64d783967ae' => 'date',
    ];

    private bool $localizedAbuseReport = false;

    public Form $form;

    protected array $requestRules = [];

    protected int $maxFileSize;

    public function __construct(Request $request)
    {
        // Get form from route model binding instead of middleware
        $this->form = $request->route('form') ?? $request->form;
        $this->maxFileSize = $this->form->workspace->max_file_size;
    }

    private function getFieldMaxFileSize($fieldProps)
    {
        return array_key_exists('max_file_size', $fieldProps) ?
            min($fieldProps['max_file_size'] * 1000000, $this->maxFileSize) : $this->maxFileSize;
    }


    /**
     * Get the validation rules that apply to the form.
     *
     * @return array
     */
    public function rules()
    {
        // Only skip validation for legitimate partial submissions (form + plan must allow it)
        if (
            $this->boolean('is_partial')
            && $this->form->enable_partial_submissions
            && $this->form->workspace->hasFeature('partial_submissions')
        ) {
            return [];
        }

        $selectionFields = collect($this->form->properties)->filter(function ($pro) {
            return in_array($pro['type'], ['select', 'multi_select']);
        });
        $data = $this->toArray();

        // Use option names instead of IDs when evaluating conditional logic. Public
        // forms expose options at the field root while editor data can still use
        // the legacy type-specific nesting.
        foreach ($selectionFields as $field) {
            $options = $field[$field['type']]['options'] ?? $field['options'] ?? [];

            if (isset($data[$field['id']]) && is_array($data[$field['id']])) {
                $data[$field['id']] = array_map(function ($val) use ($options) {
                    $tmpop = collect($options)->first(function ($op) use ($val) {
                        return isset($op['id'], $op['name']) && ($op['id'] === $val || $op['name'] === $val);
                    });
                    return isset($tmpop['name']) ? $tmpop['name'] : $val;
                }, $data[$field['id']]);
            } elseif (isset($data[$field['id']])) {
                $tmpop = collect($options)->first(function ($op) use ($field, $data) {
                    return isset($op['id'], $op['name']) && ($op['id'] === $data[$field['id']] || $op['name'] === $data[$field['id']]);
                });
                $data[$field['id']] = isset($tmpop['name']) ? $tmpop['name'] : $data[$field['id']];
            }
        }

        foreach ($this->form->properties as $property) {
            $rules = [];

            // User custom validation
            if (!(Str::of($property['type'])->startsWith('nf-')) && isset($property['validation'])) {
                $validation = $property['validation'];
                if ($this->localizedAbuseReport && $property['id'] === self::ABUSE_REPORT_URL_FIELD) {
                    $validation['error_message'] = __('abuse-report.form_url');
                }
                $rules[] = new CustomFieldValidationRule($validation, $data, $this->form);
            }
            if (
                FormLogicPropertyResolver::isRequired($property, $data, $this->form) &&
                !FormLogicPropertyResolver::isHidden($property, $data, $this->form)
            ) {
                $rules[] = 'required';

                if ($property['type'] == 'checkbox') {
                    // Required for checkboxes means true
                    $rules[] = 'accepted';
                } elseif ($property['type'] == 'rating') {
                    // For star rating, needs a minimum of 1 star
                    $rules[] = 'min:1';
                } elseif ($property['type'] == 'matrix') {
                    $rules[] = new MatrixValidationRule($property, true);
                }
            } else {
                $rules[] = 'nullable';
                if ($property['type'] == 'matrix') {
                    $rules[] = new MatrixValidationRule($property, false);
                }
            }

            // Clean id to escape "."
            $propertyId = $property['id'];
            if (in_array($property['type'], ['multi_select'])) {
                $rules[] = 'array';

                // Add min/max selection constraints for multi_select
                if (isset($property['min_selection']) && $property['min_selection'] > 0) {
                    $rules[] = 'min:' . $property['min_selection'];
                }
                if (isset($property['max_selection']) && $property['max_selection'] > 0) {
                    $rules[] = 'max:' . $property['max_selection'];
                }

                $this->requestRules[$propertyId . '.*'] = $this->getPropertyRules($property);
            } else {
                $rules = array_merge($rules, $this->getPropertyRules($property));
            }

            $this->requestRules[$propertyId] = $rules;
        }

        // Validate Captcha
        if ($this->form->use_captcha) {
            if ($this->form->captcha_provider === 'recaptcha') {
                $this->requestRules['g-recaptcha-response'] = [new ValidReCaptcha()];
            } elseif ($this->form->captcha_provider === 'hcaptcha') {
                $this->requestRules['h-captcha-response'] = [new ValidHCaptcha()];
            }
        }

        if ($this->form->workspace && $this->form->workspace->hasFeature('editable_submissions') && $this->form->editable_submissions) {
            $this->requestRules['submission_id'] = 'string';
        }

        // Add rules for metadata fields
        $this->requestRules['completion_time'] = 'nullable|integer';
        $this->requestRules['submission_id'] = 'nullable|string';
        $this->requestRules['tracking_parameters'] = 'nullable|array:' . implode(',', SubmissionAttribution::PARAMETERS);
        $this->requestRules['tracking_parameters.*'] = 'nullable|string|max:' . SubmissionAttribution::MAX_VALUE_LENGTH;

        return $this->requestRules;
    }

    /**
     * Renames validated fields (because field names are ids)
     *
     * @return array
     */
    public function attributes()
    {
        $fields = [];
        foreach ($this->form->properties as $property) {
            $name = $this->localizedAbuseReport ? (self::ABUSE_REPORT_ATTRIBUTES[$property['id']] ?? null) : null;
            $fields[$property['id']] = $name ? __('abuse-report.attributes.' . $name) : $property['name'];
        }

        return $fields;
    }

    /**
     * Get the validation messages that apply to the request.
     *
     * @return array
     */
    public function messages()
    {
        $messages = [];
        foreach ($this->form->properties as $property) {
            if ($property['type'] == 'date' && isset($property['date_range']) && $property['date_range']) {
                $messages[$property['id'] . '.0.required_with'] = __('validation.from_date_required');
                $messages[$property['id'] . '.1.required_with'] = __('validation.to_date_required');
                $messages[$property['id'] . '.0.before_or_equal'] = __('validation.from_date_before_or_equal');
            }
            if ($property['type'] == 'rating') {
                $messages[$property['id'] . '.min'] = __('validation.rating_min');
            }
            if ($property['type'] == 'multi_select') {
                if (isset($property['min_selection']) && $property['min_selection'] > 0) {
                    $messages[$property['id'] . '.min'] = __('validation.select_min', ['min' => $property['min_selection']]);
                }
                if (isset($property['max_selection']) && $property['max_selection'] > 0) {
                    $messages[$property['id'] . '.max'] = __('validation.select_max', ['max' => $property['max_selection']]);
                }
            }
        }

        return $messages;
    }

    /**
     * Return validation rules for a given form property
     */
    private function getPropertyRules($property): array
    {
        switch ($property['type']) {
            case 'text':
                if (isset($property['input_mask']) && $property['input_mask']) {
                    return ['string', new InputMaskRule($property['input_mask'])];
                }

                return ['string'];
            case 'rich_text':
            case 'signature':
                return ['string'];
            case 'number':
            case 'rating':
            case 'scale':
            case 'slider':
                return ['numeric'];
            case 'select':
            case 'multi_select':
                if (($property['allow_creation'] ?? false)) {
                    return ['string'];
                }

                $options = $this->getSelectPropertyOptions($property);

                return [function ($attribute, $value, $fail) use ($options) {
                    if (!in_array($value, $options, true)) {
                        $fail('validation.in')->translate();
                    }
                }];
            case 'checkbox':
                return ['boolean'];
            case 'url':
                if (isset($property['file_upload']) && $property['file_upload']) {
                    $this->requestRules[$property['id'] . '.*'] = [new StorageFile(
                        $this->maxFileSize,
                        form: $this->form,
                        messages: $this->abuseReportFileMessages([]),
                    )];

                    return ['array'];
                }

                return [new ValidUrl($this->localizedAbuseReport ? __('validation.url') : null)];
            case 'files':
                $allowedFileTypes = [];
                if (!empty($property['allowed_file_types'])) {
                    $allowedFileTypes = explode(',', $property['allowed_file_types']);
                }
                $this->requestRules[$property['id'] . '.*'] = [new StorageFile(
                    $this->getFieldMaxFileSize($property),
                    $allowedFileTypes,
                    $this->form,
                    $property,
                    $this->abuseReportFileMessages($allowedFileTypes),
                )];

                return ['array'];
            case 'email':
                return ['email:filter'];
            case 'date':
                if (isset($property['date_range']) && $property['date_range']) {
                    $this->requestRules[$property['id'] . '.*'] = $this->getRulesForDate($property);
                    $this->requestRules[$property['id'] . '.0'] = ['required_with:' . $property['id'] . '.1', 'before_or_equal:' . $property['id'] . '.1'];
                    $this->requestRules[$property['id'] . '.1'] = ['required_with:' . $property['id'] . '.0'];

                    return ['array', 'min:2'];
                }

                return $this->getRulesForDate($property);
            case 'phone_number':
                if (isset($property['use_simple_text_input']) && $property['use_simple_text_input']) {
                    return ['string'];
                }

                return ['string', 'min:6', new ValidPhoneInputRule()];
            default:
                return [];
        }
    }

    private function getRulesForDate($property)
    {
        if (isset($property['disable_past_dates']) && $property['disable_past_dates']) {
            return ['date', 'after:yesterday'];
        } elseif (isset($property['disable_future_dates']) && $property['disable_future_dates']) {
            return ['date', 'before:tomorrow'];
        }

        return ['date'];
    }

    private function abuseReportFileMessages(array $allowedFileTypes): array
    {
        if (!$this->localizedAbuseReport) {
            return [];
        }

        return [
            'invalid' => __('abuse-report.file.invalid'),
            'max' => __('abuse-report.file.max'),
            'type' => __('abuse-report.file.type', ['types' => implode(', ', $allowedFileTypes)]),
        ];
    }

    private function getSelectPropertyOptions($property): array
    {
        $type = $property['type'];
        $options = $property[$type]['options'] ?? $property['options'] ?? [];

        return array_column($options, 'name');
    }

    protected function prepareForValidation()
    {
        // The OpnForm abuse report can display in the language selected on the website.
        $requestedLanguage = $this->query('lang');
        $reportLanguage = $this->form->slug === self::ABUSE_REPORT_SLUG && is_string($requestedLanguage)
            ? PublicSiteLocale::language($requestedLanguage)
            : 'en';
        $this->localizedAbuseReport = $reportLanguage !== 'en';

        if ($this->localizedAbuseReport) {
            app()->setLocale($reportLanguage);
        } elseif ($this->form?->language && in_array($this->form->language, Form::LANGUAGES)) {
            app()->setLocale($this->form->language);
        }


        $receivedData = $this->toArray();
        $mergeData = [];
        $countryCodeMapper = json_decode(file_get_contents(resource_path('data/country_code_mapper.json')), true);
        collect($this->form->properties)->each(function ($property) use ($countryCodeMapper, $receivedData, &$mergeData) {
            $receivedValue = $receivedData[$property['id']] ?? null;

            if ($property['type'] === 'phone_number' && (!isset($property['use_simple_text_input']) || !$property['use_simple_text_input']) && $receivedValue && in_array($receivedValue, $countryCodeMapper)) {
                $mergeData[$property['id']] = null;
            }

            if ($property['type'] === 'rich_text' && $receivedValue) {
                $mergeData[$property['id']] = Purify::clean($receivedValue);
            }

            if ($property['type'] === 'matrix' && is_array($receivedValue)) {
                $mergeData[$property['id']] = array_intersect_key(
                    $receivedValue,
                    array_flip($property['rows'] ?? [])
                );
            }
        });

        $this->merge($mergeData);
    }
}
