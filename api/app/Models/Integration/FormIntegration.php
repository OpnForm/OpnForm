<?php

namespace App\Models\Integration;

use App\Events\Models\FormIntegrationCreated;
use App\Events\Models\FormIntegrationSaved;
use App\Models\Forms\Form;
use App\Models\OAuthProvider;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FormIntegration extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const string STATUS_ACTIVE = 'active';
    public const string STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'form_id',
        'status',
        'integration_id',
        'logic',
        'data',
        'oauth_id'
    ];

    protected $hidden = ['failure_streak'];

    protected function casts(): array
    {
        return [
            'data' => 'object',
            'logic' => 'object',
            'failure_streak' => 'array',
        ];
    }

    protected $dispatchesEvents = [
        'created' => FormIntegrationCreated::class,
        'saved' => FormIntegrationSaved::class,
    ];

    protected static function booted(): void
    {
        static::updating(function (self $integration): void {
            if ($integration->isDirty(['status', 'integration_id', 'data', 'logic'])
                && ($integration->pausesOnRepeatedFailures() || $integration->failure_streak !== null)) {
                $streak = $integration->getOriginal('failure_streak') ?? [];
                $settings = array_intersect_key($streak, ['resume_after' => true]);
                if ($integration->status === self::STATUS_ACTIVE
                    && $integration->isDirty('status')
                    && isset($streak['auto_disabled'])) {
                    $settings['resume_after'] = (float) now()->format('U.u');
                }
                if ($integration->status === self::STATUS_INACTIVE && isset($streak['auto_disabled'])) {
                    $settings['auto_disabled'] = true;
                }
                $integration->failure_streak = $settings + ['version' => (string) Str::uuid()];
            }
        });
    }

    public function usesSanitizedHttpDiagnostics(): bool
    {
        return in_array($this->integration_id, ['webhook', 'telegram'], true);
    }

    public function pausesOnRepeatedFailures(): bool
    {
        return in_array($this->integration_id, ['webhook', 'zapier'], true);
    }

    public function updateSettings(array $attributes, bool $reactivate): void
    {
        if ($this->integration_id === 'google_sheets' && ($attributes['integration_id'] ?? null) === 'google_sheets') {
            // Settings may have been opened before the sheet reserved or added columns.
            unset($attributes['data']);
        }

        if (($attributes['status'] ?? null) === self::STATUS_ACTIVE
            && isset($this->failure_streak['auto_disabled'])
            && !$reactivate) {
            $attributes['status'] = self::STATUS_INACTIVE;
        }

        $this->update($attributes);
    }

    /**
     * Relationships
     *
     * @return BelongsTo<Form, $this>
     */
    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    /** @return HasMany<FormIntegrationsEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(FormIntegrationsEvent::class, 'integration_id');
    }

    /** @return BelongsTo<OAuthProvider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(OAuthProvider::class, 'oauth_id');
    }

    /**
     * @return array<string, mixed>
     */
    public static function getAllIntegrations(): array
    {
        return json_decode(file_get_contents(resource_path('data/forms/integrations.json')), true);
    }

    public static function getIntegration($key): ?array
    {
        return self::getAllIntegrations()[$key] ?? null;
    }
}
