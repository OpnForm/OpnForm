<?php

namespace App\Models;

use App\Events\Models\UserWorkspaceCreated;
use App\Traits\EnsureUserHasWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserWorkspace extends Model
{
    use HasFactory;
    use EnsureUserHasWorkspace;

    protected $table = 'user_workspace';

    protected $fillable = [
        'user_id',
        'workspace_id',
        'role',
    ];

    protected $dispatchesEvents = [
        'created' => UserWorkspaceCreated::class,
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    protected static function boot(): void
    {
        parent::boot();

        static::deleted(function (UserWorkspace $userWorkspace): void {
            $userWorkspace->ensureUserHasWorkspace($userWorkspace->user);
        });
    }
}
