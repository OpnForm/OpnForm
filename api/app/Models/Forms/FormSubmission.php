<?php

namespace App\Models\Forms;

use App\Events\Models\FormSubmissionDeleting;
use App\Events\Models\FormSubmissionSaved;
use App\Events\Models\FormSubmissionUpdating;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Version;
use Mpociot\Versionable\VersionableTrait;
use App\Contracts\VersionableNestedDiff;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FormSubmission extends Model implements VersionableNestedDiff
{
    use HasFactory;
    use VersionableTrait;

    // Configure versioning
    protected $versionClass = Version::class;
    protected $keepOldVersions = 5;
    protected $dontVersionFields = [
        'created_at',
        'updated_at',
        'submitted_at',
    ];
    protected $hidden = ['submitted_at'];

    public const string STATUS_PARTIAL = 'partial';
    public const string STATUS_COMPLETED = 'completed';

    protected $fillable = [
        'data',
        'completion_time',
        'status',
        'meta',
        'public_id'
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'completion_time' => 'integer',
            'meta' => 'array',
            'public_id' => 'string',
            'completed_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    /**
     * The event map for the model.
     *
     * @var array<string, class-string>
     */
    protected $dispatchesEvents = [
        'deleting' => FormSubmissionDeleting::class,
        'saved' => FormSubmissionSaved::class,
        'updating' => FormSubmissionUpdating::class,
    ];

    /** @return BelongsTo<Form, $this> */
    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    /** @return HasMany<FormSubmissionFile, $this> */
    public function storedFiles(): HasMany
    {
        return $this->hasMany(FormSubmissionFile::class);
    }

    public function getVersionNestedDiffFields(): array
    {
        return ['data'];
    }
}
