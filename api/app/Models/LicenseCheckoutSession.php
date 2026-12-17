<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LicenseCheckoutSession extends Model
{
    public const string STATUS_PENDING = 'pending';
    public const string STATUS_COMPLETED = 'completed';

    protected $fillable = [
        'stripe_session_id',
        'billing_email',
        'plan',
        'period',
        'license_key_id',
        'status',
        'expires_at',
        'license_email_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'license_email_sent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<LicenseKey, $this>
     */
    public function licenseKey(): BelongsTo
    {
        return $this->belongsTo(LicenseKey::class);
    }
}
