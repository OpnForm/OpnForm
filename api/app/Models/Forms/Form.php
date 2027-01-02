<?php

namespace App\Models\Forms;

use App\Events\Models\FormCreated;
use App\Models\Integration\FormIntegration;
use App\Models\Integration\FormZapierWebhook;
use App\Models\PdfTemplate;
use App\Models\Traits\CachableAttributes;
use App\Models\Traits\CachesAttributes;
use App\Models\User;
use App\Models\Workspace;
use Database\Factories\FormFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;
use Stevebauman\Purify\Facades\Purify;
use Carbon\Carbon;
use App\Events\Forms\FormSaved;
use App\Models\Version;
use Mpociot\Versionable\VersionableTrait;
use App\Contracts\VersionableNestedDiff;
use Illuminate\Database\Eloquent\Builder;

/**
 * @property array|null $removed_properties
 */
class Form extends Model implements CachableAttributes, VersionableNestedDiff
{
    use CachesAttributes;

    use HasFactory;
    use HasSlug;
    use SoftDeletes;
    use VersionableTrait;

    // Configure versioning
    protected $versionClass = Version::class;
    protected $keepOldVersions = 5;
    protected $dontVersionFields = [
        'created_at',
        'updated_at',
        'deleted_at',
        'workspace_id',
        'creator_id',
        'removed_properties',
        'share_url'
    ];

    private ?array $fileFieldSources = null;
    private array $fileFieldIds = [];

    public const array DARK_MODE_VALUES = ['auto', 'light', 'dark'];

    public const string DEFAULT_COLOR = '#2563EB';

    public const array SIZES = ['sm', 'md', 'lg'];

    public const array BORDER_RADIUS = ['none', 'small', 'full'];

    public const array THEMES = ['default', 'simple', 'notion', 'minimal', 'transparent'];

    public const array PRESENTATION_STYLES = ['classic', 'focused'];

    public const array WIDTHS = ['centered', 'full'];

    public const array VISIBILITY = ['public', 'draft', 'closed'];

    public const array SUBMISSION_RETENTION_UNITS = ['day', 'week', 'month', 'year'];

    public const array LANGUAGES = [
        'ar',
        'bn',
        'ca',
        'cs',
        'de',
        'en',
        'es',
        'eu',
        'fr',
        'gl',
        'hi',
        'hu',
        'it',
        'ja',
        'jv',
        'ko',
        'mr',
        'nl',
        'pa',
        'pl',
        'pt',
        'ru',
        'sk',
        'sr',
        'sv',
        'ta',
        'te',
        'tr',
        'uk',
        'ur',
        'vi',
        'zh',
    ];

    protected $attributes = ['color' => self::DEFAULT_COLOR];

    private ?string $dateFieldIndexSource = null;

    /** @var array<string, bool> */
    private array $dateFieldTimeSettings = [];

    protected $fillable = [
        'workspace_id',
        'creator_id',
        'properties',
        'computed_variables',
        'removed_properties',

        'title',
        'tags',
        'visibility',

        // Customization
        'language',
        'font_family',
        'custom_domain',
        'size',
        'border_radius',
        'theme',
        'presentation_style',
        'width',
        'layout_rtl',
        'cover_picture',
        'cover_settings',
        'logo_picture',
        'dark_mode',
        'color',
        'uppercase_labels',
        'no_branding',
        'transparent_background',
        'translations',

        // Settings
        'settings',

        // Custom Code
        'custom_code',
        'custom_css',

        // Submission
        'submit_button_text',
        'database_fields_update',
        'clear_empty_fields_on_update',
        're_fillable',
        're_fill_button_text',
        'submitted_text',
        'redirect_url',
        'use_captcha',
        'captcha_provider',
        'closes_at',
        'closed_text',
        'max_submissions_count',
        'max_submissions_reached_text',
        'editable_submissions',
        'editable_submissions_button_text',
        'pdf_download_enabled',
        'pdf_download_button_text',
        'pdf_template_id',
        'confetti_on_submission',
        'show_progress_bar',
        'auto_save',
        'auto_focus',
        'enable_partial_submissions',
        'enable_ip_tracking',
        'submission_retention_value',
        'submission_retention_unit',

        // Security & Privacy
        'can_be_indexed',
        'password',
        'share_submission_data_with_parent',

        // Custom SEO
        'seo_meta',

        // Analytics
        'analytics',
    ];

    protected function casts(): array
    {
        return [
            'properties' => 'array',
            'computed_variables' => 'array',
            'database_fields_update' => 'array',
            'closes_at' => 'datetime',
            'tags' => 'array',
            'removed_properties' => 'array',
            'seo_meta' => 'object',
            'cover_settings' => 'array',
            'translations' => 'array',
            'enable_partial_submissions' => 'boolean',
            'enable_ip_tracking' => 'boolean',
            'submission_retention_value' => 'integer',
            'auto_save' => 'boolean',
            'share_submission_data_with_parent' => 'boolean',
            'pdf_download_enabled' => 'boolean',
            'clear_empty_fields_on_update' => 'boolean',
            'presentation_style' => 'string',
            'settings' => 'array',
            'analytics' => 'array',
        ];
    }

    protected $appends = [
        'share_url',
    ];

    protected $hidden = [
        'workspace_id',
        'redirect_url',
        'database_fields_update',
        'password',
        'tags',
        'removed_properties',
        'submission_retention_value',
        'submission_retention_unit',
    ];

    protected $cachableAttributes = [
        'views_count',
        'max_file_size',
        'submissions_count',
    ];

    /**
     * The event map for the model.
     *
     * @var array<string, class-string>
     */
    protected $dispatchesEvents = [
        'created' => FormCreated::class,
        'saved' => FormSaved::class,
    ];

    /**
     * The ids of the internal fields: filled by the form's team only, never shown to respondents.
     */
    public function internalFieldIds(): array
    {
        return collect($this->properties ?? [])
            ->filter(fn ($property): bool => is_array($property) && ($property['internal'] ?? false) === true)
            ->pluck('id')
            ->all();
    }

    public function getShareUrlAttribute(): string
    {
        if ($this->custom_domain) {
            return 'https://' . $this->custom_domain . '/forms/' . $this->slug;
        }

        return front_url('/forms/' . $this->slug);
    }

    public function getSubmissionsUrlAttribute(): string
    {
        if ($this->custom_domain) {
            return 'https://' . $this->custom_domain . '/forms/' . $this->slug . '/show/submissions';
        }

        return front_url('/forms/' . $this->slug . '/show/submissions');
    }

    public function getEditUrlAttribute(): string
    {
        return front_url('/forms/' . $this->slug . '/show');
    }

    public function getSubmissionsCountAttribute(): int
    {
        // If hydrated from withCount, use it directly (no cache needed)
        if (isset($this->attributes['submissions_count'])) {
            return $this->attributes['submissions_count'];
        }

        // Fallback to cached query for individual form access
        return $this->remember('submissions_count', 15 * 60, function (): int {
            return $this->submissions()->where('status', FormSubmission::STATUS_COMPLETED)->count();
        });
    }

    public function getViewsCountAttribute(): int
    {
        // If preloaded via scope, use the combined count
        if (isset($this->attributes['total_views_count'])) {
            return (int) $this->attributes['total_views_count'];
        }

        // Redis may return cached numeric values as strings on a cache hit.
        return (int) $this->remember('views_count', 15 * 60, fn (): int => $this->calculateTotalViews());
    }

    /**
     * Calculate total views from both views table and statistics table
     */
    private function calculateTotalViews(): int
    {
        $directViews = $this->views()->count();
        $statisticsViews = $this->getStatisticsViewsSum();
        return $directViews + $statisticsViews;
    }

    /**
     * Get views sum from statistics table (database agnostic)
     */
    private function getStatisticsViewsSum(): int
    {
        return (int) $this->statistics()->sum(
            config('database.default') === 'mysql'
                ? DB::raw("CAST(JSON_EXTRACT(data, '$.views') AS SIGNED)")
                : DB::raw("CAST(data->>'views' AS INTEGER)")
        );
    }

    /**
     * Scope to efficiently load total views count
     */
    public function scopeWithTotalViews($query): Builder
    {
        $statisticsExpression = config('database.default') === 'mysql'
            ? 'SUM(CAST(JSON_EXTRACT(data, "$.views") AS SIGNED))'
            : 'SUM(CAST(data->>\'views\' AS INTEGER))';

        return $query->selectRaw(
            'COALESCE((SELECT COUNT(*) FROM form_views WHERE form_views.form_id = forms.id), 0) + ' .
                'COALESCE((SELECT ' . $statisticsExpression . ' FROM form_statistics WHERE form_statistics.form_id = forms.id), 0) AS total_views_count'
        );
    }

    public function setSubmittedTextAttribute($value): void
    {
        // Strip out unwanted html
        $this->attributes['submitted_text'] = Purify::clean($value);
    }

    public function setTagsAttribute($value): void
    {
        if ($value == '') {
            $value = null;
        }
        $this->attributes['tags'] = json_encode($value);
    }

    public function setClosesAtAttribute($value): void
    {
        $this->attributes['closes_at'] = ($value) ? Carbon::parse($value)->setTimezone('UTC') : null;
    }

    public function getClosesAtAttribute($value): ?string
    {
        if (!$value) {
            return $value;
        }
        // Retrieve the desired timezone from the request or default to 'UTC'
        $timezone = request()->get('timezone', 'UTC');
        return Carbon::parse($value)->setTimezone($timezone)->toIso8601String();
    }

    public function getIsClosedAttribute(): bool
    {
        return $this->visibility === 'closed' || ($this->closes_at && now()->gt($this->closes_at));
    }

    public function getFormPendingSubmissionKeyAttribute(): ?string
    {
        if ($this->updated_at?->timestamp) {
            return 'openform-' . $this->id . '-pending-submission-' . substr($this->updated_at->timestamp, -6);
        }

        return null;
    }

    public function getMaxNumberOfSubmissionsReachedAttribute(): bool
    {
        return $this->max_submissions_count && $this->max_submissions_count <= $this->submissions_count;
    }

    public function setClosedTextAttribute($value): void
    {
        $this->attributes['closed_text'] = Purify::clean($value);
    }

    public function setMaxSubmissionsReachedTextAttribute($value): void
    {
        $this->attributes['max_submissions_reached_text'] = Purify::clean($value);
    }

    public function getHasPasswordAttribute(): bool
    {
        return !empty($this->password);
    }

    public function getMaxFileSizeAttribute(): int
    {
        return $this->remember('max_file_size', 15 * 60, function (): int {
            return $this->workspace->max_file_size;
        });
    }

    /** Returns null when the form has no matching date field. */
    public function dateFieldIncludesTime(string $fieldId): ?bool
    {
        // Compare the current JSON so edits and refreshes invalidate the index without recasting it per condition.
        $source = $this->attributes['properties'] ?? null;
        if ($source !== $this->dateFieldIndexSource) {
            $settings = [];
            foreach ($this->getAttribute('properties') ?? [] as $field) {
                if (($field['type'] ?? null) === 'date' && isset($field['id'])) {
                    $settings[$field['id']] = (bool) ($field['with_time'] ?? false);
                }
            }
            $this->dateFieldTimeSettings = $settings;
            $this->dateFieldIndexSource = $source;
        }

        return $this->dateFieldTimeSettings[$fieldId] ?? null;
    }

    protected function removedProperties(): Attribute
    {
        return Attribute::make(
            get: function ($value): mixed {
                return $value ? json_decode($value, true) : [];
            }
        );
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function requireWorkspace(): Workspace
    {
        return $this->workspace ?? throw (new ModelNotFoundException())->setModel(Workspace::class, [$this->workspace_id]);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    /** Include historical fields when collecting uploads for deletion. */
    public function submissionFileFieldIds(): array
    {
        $sources = [$this->attributes['properties'] ?? null, $this->attributes['removed_properties'] ?? null];
        if ($sources !== $this->fileFieldSources) {
            $ids = [];
            foreach (array_merge($this->getAttribute('properties') ?? [], $this->getAttribute('removed_properties') ?? []) as $field) {
                $type = $field['type'] ?? null;
                if (in_array($type, ['files', 'signature'], true) || ($type === 'url' && ($field['file_upload'] ?? false))) {
                    $id = $field['id'] ?? null;
                    if ($id !== null && $id !== '') {
                        $ids[$id] = true;
                    }
                }
            }

            $this->fileFieldIds = $ids;
            $this->fileFieldSources = $sources;
        }

        return $this->fileFieldIds;
    }

    /** @return HasMany<FormSubmission, $this> */
    public function submissions(): HasMany
    {
        return $this->hasMany(FormSubmission::class);
    }

    /** @return HasMany<FormView, $this> */
    public function views(): HasMany
    {
        return $this->hasMany(FormView::class);
    }

    /** @return HasMany<FormStatistic, $this> */
    public function statistics(): HasMany
    {
        return $this->hasMany(FormStatistic::class);
    }

    /** @return HasMany<FormZapierWebhook, $this> */
    public function zappierHooks(): HasMany
    {
        return $this->hasMany(FormZapierWebhook::class);
    }

    /** @return HasMany<FormIntegration, $this> */
    public function integrations(): HasMany
    {
        return $this->hasMany(FormIntegration::class);
    }

    /** @return HasMany<PdfTemplate, $this> */
    public function pdfTemplates(): HasMany
    {
        return $this->hasMany(PdfTemplate::class);
    }

    /** @return BelongsTo<PdfTemplate, $this> */
    public function pdfDownloadTemplate(): BelongsTo
    {
        return $this->belongsTo(PdfTemplate::class, 'pdf_template_id');
    }

    /**
     * Config/options
     */
    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->doNotGenerateSlugsOnUpdate()
            ->generateSlugsFrom(function (Form $form): string {
                return $form->title . ' ' . Str::random(6);
            })
            ->saveSlugsTo('slug');
    }

    public static function newFactory(): FormFactory
    {
        return FormFactory::new();
    }

    public static function booted(): void
    {
        static::deleting(function (Form $form): void {
            $form->integrations()
                ->lazyById()
                ->each(function (FormIntegration $integration): void {
                    $integration->delete();
                });
        });
    }

    /**
     * List of attribute names that should receive nested (deep) diffing for versions.
     *
     * @return array<int, string>
     */
    public function getVersionNestedDiffFields(): array
    {
        return ['properties'];
    }
}
