<?php

namespace App\Http\Requests;

use App\Http\Requests\Workspace\CustomDomainRequest;
use App\Models\Forms\Form;
use App\Rules\CustomSlugRule;
use App\Rules\ComputedVariablesRule;
use App\Rules\FormPropertiesRule;
use App\Rules\FormRedirectUrlRule;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;
use App\Rules\CssOnlyRule;
use App\Service\Forms\FormDataNormalizer;
use App\Service\Forms\FormStructureValidator;
use App\Service\Forms\FormValidationIssueMapper;

/**
 * Abstract class to validate create/update forms
 *
 * Class UserFormRequest
 */
abstract class UserFormRequest extends \Illuminate\Foundation\Http\FormRequest
{
    public ?Form $form;

    public function __construct(Request $request)
    {
        // Get form from route model binding instead of middleware
        $this->form = $request->route('form');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(app(FormDataNormalizer::class)->normalize($this->all()));
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $storedFields = $this->form->database_fields_update ?? [];
            $matchingFields = $this->input('database_fields_update', $storedFields);
            $properties = $this->input('properties');
            if (!is_array($properties) || !is_array($matchingFields) || $matchingFields === []) {
                return;
            }

            $matchingIds = array_map(fn ($id): ?string => is_string($id) || is_int($id) ? (string) $id : null, $matchingFields);
            $generatedMatchingFields = fn (array $properties): array => collect($properties)
                ->filter(fn ($field): bool => ($field['type'] ?? null) === 'text'
                    && (($field['generates_uuid'] ?? false) || ($field['generates_auto_increment_id'] ?? false))
                    && is_string($field['id'] ?? null)
                    && in_array($field['id'], $matchingIds, true))
                ->pluck('id')
                ->sort()
                ->values()
                ->all();

            $invalidFields = $generatedMatchingFields($properties);
            if ($invalidFields === []
                || ($matchingFields === $storedFields && $invalidFields === $generatedMatchingFields($this->form->properties ?? []))) {
                return;
            }

            $validator->errors()->add('database_fields_update', 'Server-generated IDs cannot be used to match existing submissions.');
        }];
    }

    /**
     * Handle a failed validation attempt.
     *
     * @return never
     * @throws \Illuminate\Validation\ValidationException
     */
    protected function failedValidation(Validator $validator): never
    {
        // Log validation errors to default log and Slack
        $errors = $validator->errors()->toArray();
        $requestData = $this->except(['password']); // Exclude sensitive data

        $logData = [
            'errors' => $errors,
            'request_data' => $requestData,
            'ip' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'route' => request()->route()->getName() ?? request()->path()
        ];

        // Log to both default channel and Slack
        if (! app()->environment('testing') && ! $this->routeIs('open.forms.validate-definition')) {
            Log::channel('slack_errors')->warning(
                'Frontend validation bypass detected in form submission',
                $logData
            );
        }

        $issueMapper = app(FormValidationIssueMapper::class);
        $issues = $issueMapper->fromErrors($errors);

        throw new ValidationException($validator, response()->json([
            'message' => $issueMapper->summary($issueMapper->count($errors)),
            'errors' => $errors,
            'issues' => $issues,
        ], 422));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules(): array
    {
        // Get the workspace from the form being updated or the current user's workspace
        $workspace = null;

        // For update requests, try to get the workspace from the form
        if ($this->form) {
            $workspace = $this->form->workspace;
        }
        // For create requests, get the workspace from the workspace parameter
        elseif ($this->route('workspace')) {
            $workspace = $this->route('workspace');
        }
        // Otherwise, try to get from the request attribute
        elseif ($this->get('workspace_id')) {
            $workspace = \App\Models\Workspace::find($this->get('workspace_id'));
        }

        $pdfTemplateIdRules = [
            Rule::excludeIf($this->form === null),
            'nullable',
            'integer',
        ];

        if ($this->form) {
            $pdfTemplateIdRules[] = Rule::exists('pdf_templates', 'id')
                ->where(fn ($query): \Illuminate\Database\Query\Builder => $query->where('form_id', $this->form->id));
        }

        return [
            // Form Info
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'tags' => 'nullable|array',
            'visibility' => ['required', Rule::in(Form::VISIBILITY)],

            // Customization
            'language' => ['required', Rule::in(Form::LANGUAGES)],
            'font_family' => 'string|nullable',
            'theme' => ['required', Rule::in(Form::THEMES)],
            'presentation_style' => ['required', Rule::in(Form::PRESENTATION_STYLES)],
            'width' => ['required', Rule::in(Form::WIDTHS)],
            'size' => ['required', Rule::in(Form::SIZES)],
            'layout_rtl' => 'boolean',
            'border_radius' => ['required', Rule::in(Form::BORDER_RADIUS)],
            'dark_mode' => ['required', Rule::in(Form::DARK_MODE_VALUES)],
            'color' => 'required|string',
            'uppercase_labels' => 'required|boolean',
            'no_branding' => 'required|boolean',
            'transparent_background' => 'required|boolean',
            'translations' => 'nullable|array',
            'closes_at' => 'date|nullable',
            'closed_text' => 'string|nullable',
            'logo_picture' => 'url|nullable',

            // Cover
            'cover_picture' => 'url|nullable',
            'cover_settings' => 'nullable|array',
            'cover_settings.focal_point' => 'sometimes|nullable|array',
            'cover_settings.focal_point.x' => 'sometimes|nullable|numeric|min:0|max:100',
            'cover_settings.focal_point.y' => 'sometimes|nullable|numeric|min:0|max:100',
            'cover_settings.brightness' => 'sometimes|nullable|integer|min:-100|max:100',

            // Custom Code
            'custom_code' => 'string|nullable',
            'custom_css' => ['string', 'nullable', new CssOnlyRule()],

            // Submission
            'submit_button_text' => 'nullable|string|max:50',
            're_fillable' => 'boolean',
            're_fill_button_text' => 'nullable|string|max:50',
            'pdf_download_enabled' => 'boolean',
            'pdf_download_button_text' => 'nullable|string|max:50',
            'pdf_template_id' => $pdfTemplateIdRules,
            'submitted_text' => 'string|max:10000',
            'redirect_url' => ['bail', 'nullable', 'string', new FormRedirectUrlRule($this->form?->redirect_url)],
            'database_fields_update' => 'nullable|array',
            'max_submissions_count' => 'integer|nullable|min:1',
            'max_submissions_reached_text' => 'string|nullable',
            'editable_submissions' => 'boolean|nullable',
            'editable_submissions_button_text' => 'string|min:1|max:50',
            'confetti_on_submission' => 'boolean',
            'show_progress_bar' => 'boolean',
            'auto_save' => 'boolean',
            'auto_focus' => 'boolean',
            'enable_partial_submissions' => 'boolean',
            'enable_ip_tracking' => 'boolean',
            'submission_retention_value' => [
                'nullable',
                'integer',
                'min:1',
                'max:3650',
                'required_with:submission_retention_unit',
            ],
            'submission_retention_unit' => [
                'nullable',
                Rule::in(Form::SUBMISSION_RETENTION_UNITS),
                'required_with:submission_retention_value',
            ],

            // Properties - Single-pass validation for performance
            // Replaces ~35 wildcard rules (properties.*) with one efficient rule
            'properties' => ['required', 'array', 'max:'.FormStructureValidator::MAX_PROPERTY_COUNT, new FormPropertiesRule($workspace)],

            // Computed Variables - Single-pass validation with formula syntax checking
            'computed_variables' => ['nullable', 'array', new ComputedVariablesRule()],

            // Security & Privacy
            'can_be_indexed' => 'boolean',
            'share_submission_data_with_parent' => 'sometimes|boolean',
            'password' => 'sometimes|nullable',
            'use_captcha' => 'boolean',
            'captcha_provider' => ['sometimes', Rule::in(['recaptcha', 'hcaptcha'])],
            'slug' => [new CustomSlugRule($this->form)],

            // Custom SEO
            'seo_meta' => 'nullable|array',
            'custom_domain' => 'sometimes|nullable|regex:' . CustomDomainRequest::CUSTOM_DOMAINS_REGEX,

            // Settings
            'settings' => 'nullable|array',
            'settings.navigation_arrows' => 'sometimes|boolean',
            'settings.auto_next' => 'sometimes|boolean',

            // Analytics
            'analytics' => 'nullable|array',
            'analytics.provider' => ['nullable', Rule::in(['meta_pixel', 'google_analytics', 'gtm'])],
            'analytics.tracking_id' => [
                'nullable',
                'string',
                'max:50',
                'regex:/^[A-Za-z0-9\-_\.]+$/', // Only allow safe characters (alphanumeric, dash, underscore, dot)
                'required_if:analytics.provider,meta_pixel,google_analytics,gtm',
            ],
        ];
    }

    /**
     * Get the validation messages that apply to the request.
     *
     * @return array
     */
    public function messages(): array
    {
        // Note: Property-specific messages are now handled by FormPropertiesRule
        // for better performance (single-pass validation)
        return [
            'title.max' => 'Form name must be 255 characters or fewer.',
        ];
    }
}
