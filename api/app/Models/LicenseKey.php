<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LicenseKey extends Model
{
    public const string STATUS_ACTIVE = 'active';
    public const string STATUS_EXPIRED = 'expired';
    public const string STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'license_key',
        'stripe_customer_id',
        'stripe_subscription_id',
        'billing_email',
        'status',
        'plan',
        'features',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'features' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<LicenseCheckoutSession, $this>
     */
    public function checkoutSessions(): HasMany
    {
        return $this->hasMany(LicenseCheckoutSession::class);
    }

    /**
     * @return HasMany<LicenseActivation, $this>
     */
    public function activations(): HasMany
    {
        return $this->hasMany(LicenseActivation::class);
    }

    public function isActive(): bool
    {
        if ($this->status !== self::STATUS_ACTIVE) {
            return false;
        }

        if ($this->expires_at && $this->expires_at->isPast()) {
            return false;
        }

        return true;
    }

    public function scopeActive($query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public static function defaultEnterpriseFeatures(): array
    {
        return [
            'sso' => true,
            'multiOrg' => true,
            'whitelabel' => true,
            'custom_smtp' => true,
            'audit_logs' => true,
            'external_storage' => true,
            'custom_code' => true,
        ];
    }
}
