<?php

namespace App\Models;

use App\Models\Billing\Subscription;
use App\Models\Forms\Form;
use App\Models\Traits\CachableAttributes;
use App\Models\Traits\CachesAttributes;
use App\Service\Billing\BillingStateResolver;
use App\Service\Billing\PlanAccessService;
use App\Service\Billing\PlanOverrideResolver;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Collection;

/**
 * @property-read int|null $forms_count
 * @property-read Pivot|null $pivot
 */
class Workspace extends Model implements CachableAttributes
{
    use CachesAttributes;
    use HasFactory;

    public const int MAX_FILE_SIZE_FREE = 5000000; // 5 MB

    public const int MAX_FILE_SIZE_PRO = 50000000; // 50 MB

    public const int MAX_DOMAIN_PRO = 1;

    private const int CACHE_TTL = 15 * 60;

    protected $fillable = [
        'name',
        'icon',
        'user_id',
        'custom_domain',
        'settings',
        'plan_overrides',
        'plan_overrides_subscription_id',
    ];

    protected $dispatchesEvents = [
        'created' => \App\Events\Models\WorkspaceCreated::class,
    ];

    protected $appends = [
        'plan_tier',
        'is_trialing',
        'users_count',
        'is_yearly_plan',
    ];

    protected function casts(): array
    {
        return [
            'custom_domains' => 'array',
            'settings' => 'array',
            'plan_overrides' => 'array',
            'plan_overrides_subscription_id' => 'integer',
        ];
    }

    protected $cachableAttributes = [
        'plan_tier',
        'is_trialing',
        'is_risky',
        'is_yearly_plan',
        'billing_state',
        'submissions_count',
        'max_file_size',
        'custom_domain_count',
        'users_count',
    ];

    /**
     * Flush workspace cache and also flush owners' cache because plan-derived state is shared.
     */
    public function flushWithOwners(): bool
    {
        $result = $this->flush();

        foreach ($this->owners as $owner) {
            $owner->flush();
        }

        return $result;
    }

    public function getMaxFileSizeAttribute(): int
    {
        if (!pricing_enabled()) {
            return self::MAX_FILE_SIZE_PRO;
        }

        return $this->remember('max_file_size', self::CACHE_TTL, function (): int {
            // 1. Check workspace-level override
            $overrideLimit = app(PlanOverrideResolver::class)
                ->getEffectiveOverrides($this)['limits']['file_upload_size'] ?? null;
            if ($overrideLimit !== null) {
                return (int) $overrideLimit;
            }

            // 2. Check for AppSumo/License limits (take precedence over tier)
            foreach ($this->owners as $owner) {
                if ($license = $owner->activeLicense()) {
                    return $license->max_file_size;
                }
            }

            // 3. Use tier-based limit from config
            $tier = $this->plan_tier;

            return config("plans.limits.file_upload_size.{$tier}") ?? self::MAX_FILE_SIZE_FREE;
        });
    }

    public function getCustomDomainCountLimitAttribute(): ?int
    {
        if (!pricing_enabled()) {
            return null;
        }

        return $this->remember('custom_domain_count', self::CACHE_TTL, function (): ?int {
            // 1. Check workspace-level override
            $overrideLimit = app(PlanOverrideResolver::class)
                ->getEffectiveOverrides($this)['limits']['custom_domain_count'] ?? null;
            if ($overrideLimit !== null) {
                return (int) $overrideLimit;
            }

            // 2. Check for AppSumo/License limits (take precedence over tier)
            foreach ($this->owners as $owner) {
                if ($license = $owner->activeLicense()) {
                    return $license->custom_domain_limit_count;
                }
            }

            // 3. Use tier-based limit from config
            $tier = $this->plan_tier;

            return config("plans.limits.custom_domain_count.{$tier}") ?? 0;
        });
    }

    /**
     * Get the workspace's effective plan tier.
     * Checks overrides first, then highest owner tier.
     *
     * @return string One of: 'free', 'pro', 'business', 'enterprise'
     */
    public function getPlanTierAttribute(): string
    {
        return app(PlanAccessService::class)->getTier($this);
    }

    public function getIsTrialingAttribute(): bool
    {
        if (!pricing_enabled()) {
            return false;    // If no paid plan so FALSE for ALL
        }

        return $this->remember('is_trialing', self::CACHE_TTL, function (): bool {
            // Make sure at least one owner is trialing
            $owners = $this->relationLoaded('users')
                ? $this->users->where('pivot.role', 'admin')
                : $this->owners()->get();

            foreach ($owners as $owner) {
                if ($owner->onTrial()) {
                    return true;
                }
            }

            return false;
        });
    }

    public function getIsRiskyAttribute(): bool
    {
        return $this->remember('is_risky', self::CACHE_TTL, function (): bool {
            foreach ($this->owners as $owner) {
                if (!$owner->is_risky) {
                    return false;
                }
            }

            return true;
        });
    }

    public function getIsYearlyPlanAttribute(): bool
    {
        if (!pricing_enabled()) {
            return false;
        }

        return $this->remember('is_yearly_plan', self::CACHE_TTL, fn (): bool => app(BillingStateResolver::class)->isYearly($this));
    }

    public function getSubmissionsCountAttribute(): int
    {
        return $this->remember('submissions_count', self::CACHE_TTL, function (): int {
            $total = 0;
            // Use loaded relationship if available to avoid queries
            $forms = $this->relationLoaded('forms')
                ? $this->forms
                : $this->forms()->get();

            foreach ($forms as $form) {
                $total += $form->submissions_count;
            }

            return $total;
        });
    }

    public function getUsersCountAttribute(): int
    {
        return $this->remember('users_count', self::CACHE_TTL, function (): int {
            // Use loaded relationship if available to avoid queries
            if ($this->relationLoaded('users')) {
                return $this->users->count();
            }
            return $this->users()->count();
        });
    }

    /**
     * Relationships
     *
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /**
     * @return HasMany<UserInvite, $this>
     */
    public function invites(): HasMany
    {
        return $this->hasMany(UserInvite::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function owners(): BelongsToMany
    {
        return $this->users()->wherePivot('role', 'admin');
    }

    public function planOverridesSubscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class, 'plan_overrides_subscription_id');
    }

    /**
     * Get workspace owners who have an active billing relationship.
     * Returns all admins if workspace has effective tier overrides (paid without subscription is valid).
     */
    public function billingOwners(): Collection
    {
        $overrides = app(PlanOverrideResolver::class)->getEffectiveOverrides($this);
        if (!empty($overrides['tier'])) {
            return $this->owners;
        }

        return $this->owners->filter(fn ($owner): bool => $owner->is_subscribed);
    }

    /**
     * @return HasMany<Form, $this>
     */
    public function forms(): HasMany
    {
        return $this->hasMany(Form::class);
    }

    /**
     * Get the OIDC identity connections for this workspace.
     *
     * @return HasMany<\App\Enterprise\Oidc\Models\IdentityConnection, $this>
     */
    public function identityConnections(): HasMany
    {
        return $this->hasMany(\App\Enterprise\Oidc\Models\IdentityConnection::class);
    }

    /**
     * Check if the given OAuthProvider ID belongs to any user in this workspace.
     */
    public function hasProvider(int $providerId): bool
    {
        // Check if there's an intersection between workspace users and the provider owner
        return $this->users()->whereHas('oauthProviders', function ($query) use ($providerId): void {
            $query->where('id', $providerId);
        })->exists();
    }

    public function isAdminUser(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        // Use loaded relationship if available to avoid queries
        if ($this->relationLoaded('users')) {
            $pivot = $this->users->firstWhere('id', $user->id)?->getRelationValue('pivot');
            if ($pivot && isset($pivot->role)) {
                return $pivot->role === User::ROLE_ADMIN;
            }
        }

        return $this->users()
            ->wherePivot('user_id', $user->id)
            ->wherePivot('role', User::ROLE_ADMIN)
            ->exists();
    }

    public function isReadonlyUser(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        // Use loaded relationship if available to avoid queries
        if ($this->relationLoaded('users')) {
            $pivot = $this->users->firstWhere('id', $user->id)?->getRelationValue('pivot');
            if ($pivot && isset($pivot->role)) {
                return $pivot->role === User::ROLE_READONLY;
            }
        }

        return $this->users()
            ->wherePivot('user_id', $user->id)
            ->wherePivot('role', User::ROLE_READONLY)
            ->exists();
    }

    /**
     * Check if workspace has access to a specific feature.
     * Considers workspace overrides and tier-based access.
     */
    public function hasFeature(string $feature): bool
    {
        return $this->remember('has_feature_' . $feature, self::CACHE_TTL, function () use ($feature): bool {
            return app(PlanAccessService::class)->hasFeature($this, $feature);
        });
    }

    public function requireFeature(string $feature): void
    {
        app(PlanAccessService::class)->requireFeature($this, $feature);
    }
}
