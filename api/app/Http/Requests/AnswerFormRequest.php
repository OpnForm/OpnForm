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
use App\Rules\VerifyStripePayment;
use App\Service\Forms\FormLogicPropertyResolver;
use App\Service\Forms\SubmissionUrlService;
use App\Service\Forms\SubmissionFilePathService;
use App\Service\Forms\FormPaymentService;
use App\Service\Forms\SubmissionAttribution;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Stevebauman\Purify\Facades\Purify;

class AnswerFormRequest extends FormRequest
{
    public Form $form;

    protected array $requestRules = [];

    protected int $maxFileSize;

    private ?VerifyStripePayment $paymentRule = null;

    public function __construct(Request $request)
    {
        // Get form from route model binding instead of middleware
        $this->form = $request->route('form') ?? $request->form;
        $this->maxFileSize = $this->form->workspace->max_file_size;
    }

    public function authorize(): bool
    {
        return !$this->routeIs('forms.answer') || Gate::allows('answer', $this->form);
    }

    public function isPartialSubmission(): bool
    {
        return $this->boolean('is_partial')
            && $this->form->enable_partial_submissions
            && $this->form->workspace->hasFeature('partial_submissions');
    }

    public function after(FormPaymentService $payments): array
    {
        if (!$this->routeIs('forms.answer') || $this->isPrecognitive() || $this->isPartialSubmission()) {
            return [];
        }

        $this->paymentRule = new VerifyStripePayment($this->form, $payments);

        return [$this->paymentRule];
    }

    public function submissionData(): array
    {
        $data = $this->isPartialSubmission() ? $this->all() : $this->validated();

        return Arr::except($data, [VerifyStripePayment::RETRY_TOKEN_FIELD]);
    }

    /**
     * @return array{field: string, account: string, intent: string, may_claim: bool}|null
     */
    public function verifiedPayment(): ?array
    {
        return $this->paymentRule?->verifiedPayment();
    }

    private function getFieldMaxFileSize(array $fieldProps): int|float
    {
        return array_key_exists('max_file_size', $fieldProps) ?
            min($fieldProps['max_file_size'] * 1000000, $this->maxFileSize) : $this->maxFileSize;
    }


    /**
     * Get the validation rules that apply to the form.
     *
     * @return array
     */
    public function rules(): array
    {
        // Only skip validation for legitimate partial submissions (form + plan must allow it)
        if ($this->isPartialSubmission()) {
            return [];
        }

        $selectionFields = collect($this->form->properties)->filter(function ($pro): bool {
            return in_array($pro['type'], ['select', 'multi_select']);
        });
        $data = $this->toArray();

        // Use option names instead of IDs when evaluating conditional logic. Public
        // forms expose options at the field root while editor data can still use
        // the legacy type-specific nesting.
        foreach ($selectionFields as $field) {
            $options = $field[$field['type']]['options'] ?? $field['options'] ?? [];

            if (isset($data[$field['id']]) && is_array($data[$field['id']])) {
                $data[$field['id']] = array_map(function ($val) use ($options): mixed {
                    $tmpop = collect($options)->first(function ($op) use ($val): bool {
                        return isset($op['id'], $op['name']) && ($op['id'] === $val || $op['name'] === $val);
                    });
                    return isset($tmpop['name']) ? $tmpop['name'] : $val;
                }, $data[$field['id']]);
            } elseif (isset($data[$field['id']])) {
                $tmpop = collect($options)->first(function ($op) use ($field, $data): bool {
                    return isset($op['id'], $op['name']) && ($op['id'] === $data[$field['id']] || $op['name'] === $data[$field['id']]);
                });
                $data[$field['id']] = isset($tmpop['name']) ? $tmpop['name'] : $data[$field['id']];
            }
        }

        foreach ($this->form->properties as $property) {
            $rules = [];

            // User custom validation
            if (!(Str::of($property['type'])->startsWith('nf-')) && isset($property['validation'])) {
                $rules[] = (new CustomFieldValidationRule($property['validation'], $data, $this->form));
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

            if ($property['type'] === 'payment' && $this->routeIs('forms.answer')) {
                $rules[] = 'string';
                $rules[] = 'regex:/\Api_[A-Za-z0-9]{1,252}\z/';
                $this->requestRules[VerifyStripePayment::RETRY_TOKEN_FIELD] = 'nullable|string|size:64';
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
    public function attributes(): array
    {
        $fields = [];
        foreach ($this->form->properties as $property) {
            $fields[$property['id']] = $property['name'];
        }

        return $fields;
    }

    /**
     * Get the validation messages that apply to the request.
     *
     * @return array
     */
    public function messages(): array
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
    private function getPropertyRules(array $property): array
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

                return [function ($attribute, $value, $fail) use ($options): void {
                    if (!in_array($value, $options, true)) {
                        $fail('validation.in')->translate();
                    }
                }];
            case 'checkbox':
                return ['boolean'];
            case 'url':
                if (isset($property['file_upload']) && $property['file_upload']) {
                    $this->requestRules[$property['id'] . '.*'] = [
                        new StorageFile($this->maxFileSize, [], $this->form, $property, $this->editedAnswers(...)),
                    ];

                    return ['array'];
                }

                return [new ValidUrl()];
            case 'files':
                $allowedFileTypes = [];
                if (!empty($property['allowed_file_types'])) {
                    $allowedFileTypes = explode(',', $property['allowed_file_types']);
                }
                $this->requestRules[$property['id'] . '.*'] = [
                    new StorageFile($this->getFieldMaxFileSize($property), $allowedFileTypes, $this->form, $property, $this->editedAnswers(...)),
                ];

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

    private function editedAnswers(): array
    {
        return once(function (): array {
            if ($this->routeIs('open.forms.submissions.update')) {
                $submission = $this->form->submissions()->find($this->route('submission_id'));
                return $submission && $this->user()?->can('update', $submission) ? ($submission->data ?? []) : [];
            }

            $id = $this->input('submission_id');
            if ($this->routeIs('forms.answer') && is_string($id) && $this->form->editable_submissions
                && $this->form->workspace->hasFeature('editable_submissions')) {
                return SubmissionUrlService::resolveSubmission($this->form, $id)->data ?? [];
            }
            return [];
        });
    }

    private function getRulesForDate(array $property): array
    {
        if (isset($property['disable_past_dates']) && $property['disable_past_dates']) {
            return ['date', 'after:yesterday'];
        } elseif (isset($property['disable_future_dates']) && $property['disable_future_dates']) {
            return ['date', 'before:tomorrow'];
        }

        return ['date'];
    }

    private function getSelectPropertyOptions(array $property): array
    {
        $type = $property['type'];
        $options = $property[$type]['options'] ?? $property['options'] ?? [];

        return array_column($options, 'name');
    }

    protected function prepareForValidation(): void
    {
        // Set locale based on form language
        if ($this->form->language && in_array($this->form->language, Form::LANGUAGES)) {
            app()->setLocale($this->form->language);
        }


        $this->restoreEditedUploadNames();
        $receivedData = $this->toArray();
        $mergeData = [];
        $countryCodeMapper = json_decode(file_get_contents(resource_path('data/country_code_mapper.json')), true);
        collect($this->form->properties)->each(function ($property) use ($countryCodeMapper, $receivedData, &$mergeData): void {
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

    // TrimStrings can change a legacy storage key. Only restore the exact
    // names echoed by the editor for this submission and field, before validation.
    private function restoreEditedUploadNames(): void
    {
        if (!$this->isJson() || (!$this->routeIs('open.forms.submissions.update') && !$this->filled('submission_id'))) {
            return;
        }

        $raw = null;
        $input = $this->json()->all();
        foreach ($this->form->properties as $field) {
            $id = $field['id'];
            $type = $field['type'];
            if (!in_array($type, ['files', 'signature'], true) && !($type === 'url' && !empty($field['file_upload']))) {
                continue;
            }

            $value = $input[$id] ?? null;
            if ($value === null) {
                continue;
            }
            $raw ??= json_decode($this->getContent(), true) ?? [];
            if (!isset($raw[$id]) || $raw[$id] === $value) {
                continue;
            }

            $stored = (array) ($this->editedAnswers()[$id] ?? []);
            $names = array_map(fn ($name): ?string => is_string($name) ? SubmissionFilePathService::storedName($this->form, $name) : null, $stored);
            $values = (array) $value;
            foreach ((array) $raw[$id] as $index => $name) {
                if (is_string($name) && Str::trim($name) === ($values[$index] ?? null) && in_array($name, $names, true)) {
                    $values[$index] = $name;
                }
            }
            $this->json()->set((string) $id, is_array($value) ? $values : $values[0]);
        }
    }
}
