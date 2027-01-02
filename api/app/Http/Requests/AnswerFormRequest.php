<?php

namespace App\Http\Requests;

use App\Models\Forms\Form;
use App\Models\Forms\FormSubmission;
use App\Rules\CustomFieldValidationRule;
use App\Rules\InputMaskRule;
use App\Rules\MatrixValidationRule;
use App\Rules\StorageFile;
use App\Rules\ValidHCaptcha;
use App\Rules\ValidPhoneInputRule;
use App\Rules\ValidReCaptcha;
use App\Rules\ValidUrl;
use App\Rules\VerifyStripePayment;
use App\Service\Forms\FormLogicConditionChecker;
use App\Service\Forms\FormLogicPropertyResolver;
use App\Service\Forms\FormPaymentService;
use App\Service\Forms\SubmissionAttribution;
use App\Service\Forms\SubmissionUrlService;
use App\Service\Storage\FileUploadPathService;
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
     */
    public function rules(): array
    {
        // Only skip validation for legitimate partial submissions (form + plan must allow it)
        if ($this->isPartialSubmission()) {
            return [];
        }

        $properties = $this->form->properties;
        $selectionFields = collect($properties)->filter(function ($pro): bool {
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
                    return $tmpop['name'] ?? $val;
                }, $data[$field['id']]);
            } elseif (isset($data[$field['id']])) {
                $tmpop = collect($options)->first(function ($op) use ($field, $data): bool {
                    return isset($op['id'], $op['name']) && ($op['id'] === $data[$field['id']] || $op['name'] === $data[$field['id']]);
                });
                $data[$field['id']] = $tmpop['name'] ?? $data[$field['id']];
            }
        }

        // Team updates can resend historical answers against a newer form definition.
        $isTeamUpdate = $this->routeIs('open.forms.submissions.update');
        $storedAnswers = $isTeamUpdate ? [] : $this->existingPublicAnswers();

        $checker = new FormLogicConditionChecker($data, $this->form);
        $validationChecker = null;
        foreach ($properties as $property) {
            $rules = [];
            $fieldId = $property['id'];
            $answer = $data[$fieldId] ?? null;
            // Preserve historical values from a completed response when the respondent edits it.
            $isUnchanged = isset($storedAnswers[$fieldId])
                && $this->matchesStoredAnswer($property, $answer, $storedAnswers[$fieldId]);
            // Keep the new public input limits from blocking an uneditable configured answer.
            $isUneditablePrefill = !$isTeamUpdate && isset($property['prefill'])
                && $this->matchesFieldValue($property, $answer, $property['prefill'])
                && (FormLogicPropertyResolver::isHidden($property, $data, $this->form)
                    || FormLogicPropertyResolver::isDisabled($property, $data, $this->form));
            $enforceFieldLimits = !$isTeamUpdate && !$isUnchanged && !$isUneditablePrefill;

            // User custom validation
            if (!(Str::of($property['type'])->startsWith('nf-')) && isset($property['validation'])) {
                // Uniqueness rules also need the trusted form identity.
                $validationChecker ??= new FormLogicConditionChecker(array_merge($data, [
                    'form' => ['id' => $this->form->id, 'slug' => $this->form->slug],
                ]), $this->form);
                $rules[] = new CustomFieldValidationRule($property['validation'], $validationChecker);
            }

            $resolver = new FormLogicPropertyResolver($property, $checker);
            if ($resolver->shouldBeRequired() && !$resolver->shouldBeHidden()) {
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
            if ($property['type'] == 'multi_select') {
                $rules[] = 'array';

                // Add min/max selection constraints for multi_select
                if (isset($property['min_selection']) && $property['min_selection'] > 0) {
                    $rules[] = 'min:' . $property['min_selection'];
                }
                if (isset($property['max_selection']) && $property['max_selection'] > 0) {
                    $rules[] = 'max:' . $property['max_selection'];
                }

                $this->requestRules[$propertyId . '.*'] = $this->getPropertyRules($property, $enforceFieldLimits);
            } else {
                $rules = array_merge($rules, $this->getPropertyRules($property, $enforceFieldLimits));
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

    private function existingPublicAnswers(): array
    {
        $identifier = $this->get('submission_hash') ?? $this->get('submission_id');
        if (!$this->routeIs('forms.answer') || !is_string($identifier)) {
            return [];
        }

        if (!$this->form->editable_submissions || !$this->form->workspace->hasFeature('editable_submissions')) {
            return [];
        }

        $submission = SubmissionUrlService::resolveSubmission($this->form, $identifier);
        // Draft saves skip full validation. Evaluate those answers again on first completion.
        if ($submission?->status !== FormSubmission::STATUS_COMPLETED) {
            return [];
        }

        return $submission->data ?? [];
    }

    private function matchesStoredAnswer(array $property, mixed $answer, mixed $stored): bool
    {
        if ($property['type'] === 'phone_number' && !($property['use_simple_text_input'] ?? false)
            && is_string($answer) && ctype_alpha(substr($answer, 0, 2))) {
            $answer = substr($answer, 2);
        }

        if (($property['type'] === 'files' || ($property['type'] === 'url' && ($property['file_upload'] ?? false)))
            && is_array($answer) && is_array($stored)) {
            $answer = array_map(fn ($value): mixed => is_string($value)
                ? FileUploadPathService::resolveSubmissionFileUrl($value, $this->form->id) ?? $value
                : $value, $answer);
        }

        return $this->matchesFieldValue($property, $answer, $stored);
    }

    private function matchesFieldValue(array $property, mixed $answer, mixed $prefill): bool
    {
        if ($answer === $prefill) {
            return true;
        }

        // HTTP middleware can trim incoming strings before field-specific preparation.
        if (is_string($prefill)) {
            $trimmed = Str::trim($prefill);
            if ($property['type'] === 'rich_text') {
                foreach (array_unique([$prefill, $trimmed]) as $candidate) {
                    if ($candidate !== '' && $answer === Purify::clean($candidate)) {
                        return true;
                    }
                }
            } elseif ($answer === $trimmed) {
                return true;
            }
        }

        // The form hydrates numeric settings and their answers as numbers.
        return in_array($property['type'], ['number', 'rating', 'scale', 'slider'], true)
            && is_numeric($answer) && is_numeric($prefill)
            && is_finite((float) $answer) && (float) $answer === (float) $prefill;
    }

    /**
     * Return validation rules for a given form property
     */
    private function getPropertyRules(array $property, bool $enforceFieldLimits = true): array
    {
        switch ($property['type']) {
            case 'text':
                if (isset($property['input_mask']) && $property['input_mask']) {
                    return ['string', new InputMaskRule($property['input_mask']), ...($enforceFieldLimits ? $this->getMaxCharLimitRules($property) : [])];
                }

                return ['string', ...($enforceFieldLimits ? $this->getMaxCharLimitRules($property) : [])];
            case 'rich_text':
                return ['string', ...($enforceFieldLimits ? $this->getRichTextMaxCharLimitRules($property) : [])];
            case 'signature':
                return ['string'];
            case 'number':
                return ['numeric', ...($enforceFieldLimits ? $this->getNumberMaxCharLimitRules($property) : [])];
            case 'rating':
                // Same fallback as the star input: fewer than one star shows five
                $maxStars = (int) $this->getNumericSetting($property['rating_max_value'] ?? null, 5);

                return $enforceFieldLimits ? ['integer', 'between:0,' . ($maxStars < 1 ? 5 : $maxStars)] : ['numeric'];
            case 'scale':
                return $enforceFieldLimits ? $this->getRangeRules(
                    $this->getNumericSetting($property['scale_min_value'] ?? null, 1),
                    $this->getNumericSetting($property['scale_max_value'] ?? null, 5),
                    $this->getNumericSetting($property['scale_step_value'] ?? null, 1)
                ) : ['numeric'];
            case 'slider':
                if (!$enforceFieldLimits) {
                    return ['numeric'];
                }

                $min = $this->getNumericSetting($property['slider_min_value'] ?? null, 0);
                $max = max($min, $this->getNumericSetting($property['slider_max_value'] ?? null, 50));
                $step = $this->getNumericSetting($property['slider_step_value'] ?? null, 5);

                return $this->getRangeRules($min, $max, $step > 0 ? $step : 1);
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
                    $this->requestRules[$property['id'] . '.*'] = [new StorageFile($this->maxFileSize, [], $this->form)];

                    return ['array', ...($enforceFieldLimits ? $this->getFileCountRules($property) : [])];
                }

                return [new ValidUrl(), ...($enforceFieldLimits ? $this->getMaxCharLimitRules($property) : [])];
            case 'files':
                $allowedFileTypes = [];
                if (!empty($property['allowed_file_types'])) {
                    $allowedFileTypes = explode(',', $property['allowed_file_types']);
                }
                $this->requestRules[$property['id'] . '.*'] = [new StorageFile($this->getFieldMaxFileSize($property), $allowedFileTypes, $this->form, $property)];

                return ['array', ...($enforceFieldLimits ? $this->getFileCountRules($property) : [])];
            case 'email':
                return ['email:filter', ...($enforceFieldLimits ? $this->getMaxCharLimitRules($property) : [])];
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
                    return ['string', ...($enforceFieldLimits ? $this->getMaxCharLimitRules($property) : [])];
                }

                $unavailableCountries = $property['unavailable_countries'] ?? [];

                return ['string', 'min:6', new ValidPhoneInputRule(
                    $enforceFieldLimits && is_array($unavailableCountries) ? $unavailableCountries : []
                )];
            default:
                return [];
        }
    }

    /**
     * The field's max_char_limit, which the form inputs enforce with maxlength
     */
    private function getMaxCharLimit(array $property): ?int
    {
        $limit = $property['max_char_limit'] ?? null;

        return is_numeric($limit) && (int) $limit > 0 ? (int) $limit : null;
    }

    private function getMaxCharLimitRules(array $property): array
    {
        $limit = $this->getMaxCharLimit($property);

        return $limit === null ? [] : ['max:' . $limit];
    }

    /**
     * The rich text editor counts the text it shows, not the HTML around it
     */
    private function getRichTextMaxCharLimitRules(array $property): array
    {
        $limit = $this->getMaxCharLimit($property);
        if ($limit === null) {
            return [];
        }

        return [function ($attribute, $value, $fail) use ($limit): void {
            if (!is_string($value)) {
                return;
            }

            // Match the editor: formatting and line breaks do not use the character budget.
            $text = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (mb_strlen(str_replace(["\r", "\n"], '', $text)) > $limit) {
                $fail('validation.max.string')->translate(['max' => $limit]);
            }
        }];
    }

    /**
     * Numbers are typed in a text input, so the limit counts characters, not the value
     */
    private function getNumberMaxCharLimitRules(array $property): array
    {
        $limit = $this->getMaxCharLimit($property);
        if ($limit === null) {
            return [];
        }

        return [function ($attribute, $value, $fail) use ($limit): void {
            if (is_scalar($value) && mb_strlen((string) $value) > $limit) {
                $fail('validation.max.string')->translate(['max' => $limit]);
            }
        }];
    }

    private function getNumericSetting(mixed $value, float $default): float
    {
        return is_numeric($value) && is_finite((float) $value) ? (float) $value : $default;
    }

    /**
     * Scale and slider inputs only offer min, min + step, ... up to max
     */
    private function getRangeRules(float $min, float $max, float $step): array
    {
        return ['numeric', function ($attribute, $value, $fail) use ($min, $max, $step): void {
            if (!is_numeric($value)) {
                return;
            }
            $value = (float) $value;
            // The inputs add the step up in floating point, e.g. 1.2000000000000002
            $tolerance = 1e-6 * max(1, abs($step));
            if ($value < $min - $tolerance || $value > $max + $tolerance) {
                $fail('validation.between.numeric')->translate(['min' => $min, 'max' => $max]);

                return;
            }
            if ($step > 0) {
                $steps = ($value - $min) / $step;
                if (abs($steps - round($steps)) > 1e-6) {
                    $fail('validation.in')->translate();
                }
            }
        }];
    }

    /**
     * A file field takes one file unless it allows multiple
     */
    private function getFileCountRules(array $property): array
    {
        return ($property['multiple'] ?? false) ? [] : ['max:1'];
    }

    private function getRulesForDate(array $property): array
    {
        if (isset($property['disable_past_dates']) && $property['disable_past_dates']) {
            return ['date', 'after:yesterday'];
        }
        if (isset($property['disable_future_dates']) && $property['disable_future_dates']) {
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
}
