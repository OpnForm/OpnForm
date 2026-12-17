<?php

namespace App\Models;

use App\Models\Billing\Subscription;
use App\Models\Forms\Form;
use App\Models\Traits\CachableAttributes;
use App\Models\Traits\CachesAttributes;
use App\Notifications\ResetPassword;
use App\Notifications\VerifyEmail;
use App\Service\Billing\BillingStateResolver;
use App\Service\Billing\PlanAccessService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Laragear\TwoFactor\Contracts\TwoFactorAuthenticatable as TwoFactorAuthenticatableContract;
use Laragear\TwoFactor\TwoFactorAuthentication;
use Laravel\Cashier\Billable;
use Laravel\Passport\Token as PassportToken;
use Laravel\Passport\TransientToken as PassportTransientToken;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\TransientToken as SanctumTransientToken;
use Tymon\JWTAuth\Contracts\JWTSubject;
use Illuminate\Database\Eloquent\Builder;

/**
 * @property bool $two_factor_enabled
 * @property-read Pivot|null $pivot
 * @method HasMany<Subscription, $this> subscriptions()
 */
class User extends Authenticatable implements JWTSubject, CachableAttributes, TwoFactorAuthenticatableContract
{
    use Billable;
    use HasFactory;
    use Notifiable;
    use HasApiTokens;
    use CachesAttributes;
    use TwoFactorAuthentication;

    public const string ROLE_ADMIN = 'admin';
    public const string ROLE_USER = 'user';
    public const string ROLE_READONLY = 'readonly';

    public const array ROLES = [
        self::ROLE_ADMIN,
        self::ROLE_USER,
        self::ROLE_READONLY,
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'hear_about_us',
        'utm_data',
        'meta',
        'blocked_at'
    ];

    protected $dispatchesEvents = [
        'created' => \App\Events\Models\UserCreated::class,
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'auth_version',
        'remember_token',
        'hear_about_us',
        'meta'
    ];

    /**
     * The attributes that should be cast to native types.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'utm_data' => 'array',
            'meta' => 'array',
            'blocked_at' => 'datetime',
        ];
    }

    /**
     * The accessors to append to the model's array form.
     *
     * @var list<string>
     */
    protected $appends = [
        'photo_url',
        'is_blocked'
    ];

    protected $cachableAttributes = [
        'has_forms',
        'is_subscribed',
        'active_license',
        'plan_tier',
    ];

    public function ownsForm(Form $form): bool
    {
        // Use loaded relationship if available to avoid queries
        if ($this->relationLoaded('workspaces')) {
            return $this->workspaces->contains('id', $form->workspace_id);
        }

        return $this->workspaces()->where('workspaces.id', $form->workspace_id)->exists();
    }

    public function ownsWorkspace(Workspace $workspace): bool
    {
        // Use loaded relationship if available to avoid queries
        if ($this->relationLoaded('workspaces')) {
            return $this->workspaces->contains('id', $workspace->id);
        }

        return $this->workspaces()->where('workspaces.id', $workspace->id)->exists();
    }

    /**
     * Get the profile photo URL attribute.
     *
     * @return string
     */
    public function getPhotoUrlAttribute(): string
    {
        return vsprintf('https://www.gravatar.com/avatar/%s.jpg?s=200&d=%s', [
            md5(strtolower($this->email)),
            $this->name ? urlencode("https://ui-avatars.com/api/$this->name.jpg") : 'mp',
        ]);
    }

    public function getHasFormsAttribute(): bool
    {
        return $this->remember('has_forms', 10 * 60, function (): bool {
            // Use loaded relationship if available to avoid queries
            if ($this->relationLoaded('workspaces')) {
                return $this->workspaces->some(function ($workspace): bool {
                    // If workspace has forms relationship loaded, use it
                    if ($workspace->relationLoaded('forms')) {
                        return $workspace->forms->isNotEmpty();
                    }
                    // Otherwise fall back to database query for this workspace
                    return $workspace->forms()->exists();
                });
            }

            return $this->workspaces()->whereHas('forms')->exists();
        });
    }

    public function getIsSubscribedAttribute(): bool
    {
        if (!pricing_enabled()) {
            return true;
        }

        return $this->remember('is_subscribed', 5 * 60, function (): bool {
            return app(BillingStateResolver::class)->hasActivePaidSubscription($this)
                || in_array($this->email, config('opnform.extra_pro_users_emails'))
                || !is_null($this->activeLicense());
        });
    }

    public function getHasCustomerIdAttribute(): bool
    {
        return !is_null($this->stripe_id);
    }

    public function getAdminAttribute(): bool
    {
        return in_array($this->email, config('opnform.admin_emails'));
    }

    public function getModeratorAttribute(): bool
    {
        return in_array($this->email, config('opnform.moderator_emails')) || $this->admin;
    }

    public function getTemplateEditorAttribute(): bool
    {
        return $this->admin || in_array($this->email, config('opnform.template_editor_emails'));
    }

    /**
     * Get the user's current plan tier.
     * This is the SINGLE source of truth for plan status.
     *
     * @return string One of: 'free', 'pro', 'business', 'enterprise'
     */
    public function getPlanTierAttribute(): string
    {
        return app(PlanAccessService::class)->getUserTier($this);
    }

    public function getIsBlockedAttribute(): bool
    {
        return !is_null($this->blocked_at);
    }

    public function canChangeEmail(): bool
    {
        return !empty($this->password)
            && ($this->meta['signup_provider'] ?? null) !== 'oidc';
    }

    public function blockUser(string $reason, ?int $moderatorId): void
    {
        $this->blocked_at = now();
        $history = $this->meta['blocking_history'] ?? [];
        $history[] = [
            'reason' => $reason,
            'blocked_at' => $this->blocked_at,
            'blocked_by' => $moderatorId ?? null,
            'unblock_reason' => null,
            'unblocked_at' => null,
            'unblocked_by' => null,
        ];
        $this->meta = array_merge($this->meta ?? [], ['blocking_history' => $history]);
        $this->save();
    }

    public function unblockUser(string $reason, int $moderatorId): void
    {
        $this->blocked_at = null;
        $history = $this->meta['blocking_history'] ?? [];
        if (empty($history)) {
            $this->save();
            return;
        }

        $lastBlockKey = array_key_last($history);
        $history[$lastBlockKey]['unblock_reason'] = $reason;
        $history[$lastBlockKey]['unblocked_at'] = now();
        $history[$lastBlockKey]['unblocked_by'] = $moderatorId;

        $this->meta = array_merge($this->meta ?? [], ['blocking_history' => $history]);
        $this->save();
    }

    public function getLastBlock(): ?array
    {
        $history = $this->meta['blocking_history'] ?? [];
        if (empty($history)) {
            return null;
        }

        return end($history);
    }

    /**
     * =================================
     *  Helper Related
     * =================================
     */

    /**
     * Send the password reset notification.
     *
     * @param  string  $token
     * @return void
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPassword($token));
    }

    /**
     * Send the email verification notification.
     *
     * @return void
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmail());
    }

    /**
     * Sanctum and Passport both attach tokens through withAccessToken().
     * JWT authentication leaves the access token unset.
     */
    public function currentAccessToken(): PersonalAccessToken|SanctumTransientToken|PassportToken|PassportTransientToken|null
    {
        return $this->accessToken;
    }

    /**
     * @return BelongsToMany<Workspace, $this>
     */
    public function workspaces(): BelongsToMany
    {
        return $this->belongsToMany(Workspace::class);
    }

    /**
     * @return HasMany<Form, $this>
     */
    public function forms(): HasMany
    {
        return $this->hasMany(Form::class, 'creator_id');
    }

    /**
     * @return HasMany<Template, $this>
     */
    public function formTemplates(): HasMany
    {
        return $this->hasMany(Template::class, 'creator_id');
    }

    /**
     * @return HasMany<License, $this>
     */
    public function licenses(): HasMany
    {
        return $this->hasMany(License::class);
    }

    public function activeLicense(): ?License
    {
        return $this->remember('active_license', 10 * 60, function (): ?License {
            // Use loaded relationship if available - UserController loads only active licenses
            if ($this->relationLoaded('licenses')) {
                return $this->licenses->first(); // Already filtered to active in eager load
            }

            return $this->licenses()->active()->first();
        });
    }

    /**
     * Whether the user has any active paid subscription (default, pro, business, enterprise).
     */
    public function hasActivePaidSubscription(): bool
    {
        return app(BillingStateResolver::class)->hasActivePaidSubscription($this);
    }

    public function activePaidSubscription(): ?Subscription
    {
        return app(BillingStateResolver::class)->resolveActiveSubscription($this);
    }

    /**
     * =================================
     *  Oauth Related
     * =================================
     */

    /**
     * Get the oauth providers.
     *
     * @return HasMany<OAuthProvider, $this>
     */
    public function oauthProviders(): HasMany
    {
        return $this->hasMany(OAuthProvider::class);
    }

    /**
     * Get the OIDC user identities.
     *
     * @return HasMany<\App\Enterprise\Oidc\Models\UserIdentity, $this>
     */
    public function userIdentities(): HasMany
    {
        return $this->hasMany(\App\Enterprise\Oidc\Models\UserIdentity::class, 'user_id');
    }

    /**
     * @return int|null
     */
    public function getJWTIdentifier(): ?int
    {
        return $this->getKey();
    }

    /**
     * @return array
     */
    public function getJWTCustomClaims(): array
    {
        return [
            'ua' => Hash::make(request()->userAgent()),
            'auth_version' => $this->auth_version,
        ];
    }

    public function getIsRiskyAttribute(): bool
    {
        return $this->created_at->isAfter(now()->subDays(3));
    }

    public function flushCache(): void
    {
        // Clear user's own cached attributes
        $this->flush();

        // Clear related workspace caches
        $this->workspaces()->with('forms')->get()->each(function (Workspace $workspace): void {
            $workspace->flush();
            $workspace->forms->each(function (Form $form): void {
                $form->flush();
            });
        });
    }

    public static function boot(): void
    {
        parent::boot();
        static::updating(function (User $user): void {
            if ($user->isDirty('password')) {
                $user->auth_version = \Illuminate\Support\Str::random(64);
            }
        });
        static::updated(function (User $user): void {
            if (!$user->wasChanged('password')) {
                return;
            }
            $user->tokens()->delete();
            $accessTokens = \Illuminate\Support\Facades\DB::table('oauth_access_tokens')->where('user_id', $user->id);
            \Illuminate\Support\Facades\DB::table('oauth_refresh_tokens')
                ->whereIn('access_token_id', $accessTokens->select('id'))->update(['revoked' => true]);
            \Illuminate\Support\Facades\DB::table('oauth_access_tokens')->where('user_id', $user->id)->update(['revoked' => true]);
            \Illuminate\Support\Facades\DB::table('oauth_auth_codes')->where('user_id', $user->id)->update(['revoked' => true]);
        });
        static::deleting(function (User $user): void {
            // Delete all OAuth providers for this user
            $user->oauthProviders()->delete();

            // Remove user's workspace if he's the only one with this workspace
            foreach ($user->workspaces as $workspace) {
                if ($workspace->users()->count() == 1) {
                    $workspace->delete();
                } else {
                    $workspace->users()->detach($user->id);
                }
            }
        });
    }

    public function scopeWithActiveSubscription($query): Builder
    {
        return $query->whereHas('subscriptions', function ($query): void {
            $query->where(function ($q): void {
                $q->where('stripe_status', 'trialing')
                    ->orWhere('stripe_status', 'active');
            });
        });
    }
}
