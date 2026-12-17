<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class License extends Model
{
    use HasFactory;

    public const string STATUS_ACTIVE = 'active';
    public const string STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'license_key',
        'user_id',
        'license_provider',
        'status',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function scopeActive($query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function getMaxFileSizeAttribute(): int
    {
        return [
            1 => 25000000, // 25 MB,
            2 => 50000000, // 50 MB,
            3 => 75000000, // 75 MB,
        ][$this->meta['tier']];
    }

    public function getCustomDomainLimitCountAttribute(): ?int
    {
        return [
            1 => 1,
            2 => 10,
            3 => null,
        ][$this->meta['tier']];
    }

    public function getMaxUsersLimitCountAttribute(): ?int
    {
        return [
            1 => 1,
            2 => 5,
            3 => 20,
        ][$this->meta['tier']];
    }

    public static function booted(): void
    {
        static::saved(function (License $license): void {
            if ($license->user) {
                $license->user->flushCache();
            }
        });
        static::deleted(function (License $license): void {
            if ($license->user) {
                $license->user->flushCache();
            }
        });
    }
}
