<?php

namespace App\Enterprise\Oidc\Models;

use App\Models\Workspace;
use Database\Factories\IdentityConnectionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;

class IdentityConnection extends Model
{
    use HasFactory;

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory(): IdentityConnectionFactory
    {
        return IdentityConnectionFactory::new();
    }

    public const string TYPE_OIDC = 'oidc';
    public const string TYPE_SAML = 'saml';

    public const array TYPES = [
        self::TYPE_OIDC,
        self::TYPE_SAML,
    ];

    protected $fillable = [
        'workspace_id',
        'name',
        'slug',
        'domain',
        'domain_verified_at',
        'type',
        'issuer',
        'client_id',
        'client_secret',
        'scopes',
        'options',
        'redirect_path',
        'enabled',
    ];

    protected $hidden = [
        'client_secret',
    ];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'options' => 'array',
            'enabled' => 'boolean',
            'domain_verified_at' => 'datetime',
            'client_secret' => 'encrypted',
        ];
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function userIdentities(): HasMany
    {
        return $this->hasMany(UserIdentity::class, 'connection_id');
    }

    public function getRedirectUrlAttribute(): string
    {
        if ($this->redirect_path) {
            return $this->redirect_path;
        }

        return front_url("/auth/{$this->slug}/callback");
    }

    public function scopeEnabled($query): Builder
    {
        return $query->where('enabled', true);
    }

    /** @param Builder<IdentityConnection> $query */
    public function scopeRoutableOidc(Builder $query): Builder
    {
        return $query->enabled()
            ->where('type', self::TYPE_OIDC)
            ->whereNotNull('domain_verified_at');
    }

    public function scopeForWorkspace($query, ?int $workspaceId): Builder
    {
        return $query->where(function ($q) use ($workspaceId): void {
            $q->whereNull('workspace_id')
                ->orWhere('workspace_id', $workspaceId);
        });
    }

    public function scopeGlobal($query): Builder
    {
        return $query->whereNull('workspace_id');
    }
}
