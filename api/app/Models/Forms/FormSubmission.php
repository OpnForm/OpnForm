<?php

namespace App\Models\Forms;

use App\Events\Models\FormSubmissionDeleting;
use App\Events\Models\FormSubmissionSaved;
use App\Events\Models\FormSubmissionUpdating;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Version;
use Mpociot\Versionable\VersionableTrait;
use App\Contracts\VersionableNestedDiff;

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

    public const STATUS_PARTIAL = 'partial';
    public const STATUS_COMPLETED = 'completed';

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
            'submitted_at' => 'datetime',
        ];
    }

    /**
     * The event map for the model.
     *
     * @var array
     */
    protected $dispatchesEvents = [
        'deleting' => FormSubmissionDeleting::class,
        'saved' => FormSubmissionSaved::class,
        'updating' => FormSubmissionUpdating::class,
    ];

    public function scopeSearchValues(Builder $query, ?string $search): Builder
    {
        if ($search === null || $search === '') {
            return $query;
        }

        $pattern = "%{$search}%";

        // Only objects map field IDs to answers. Guard the function input even during pagination counts.
        return match ($query->getConnection()->getDriverName()) {
            'pgsql' => $query->whereRaw("EXISTS (
                SELECT 1 FROM jsonb_each_text(
                    CASE WHEN jsonb_typeof(data) = 'object' THEN data ELSE '{}'::jsonb END
                ) AS answer
                WHERE answer.value ILIKE ?
            )", [$pattern]),
            'sqlite' => $query->whereRaw("json_type(data) = 'object' AND EXISTS (
                SELECT 1 FROM json_each(data) AS answer
                WHERE CASE WHEN answer.type IN ('true', 'false') THEN answer.type
                           ELSE CAST(answer.value AS TEXT) END LIKE ?
            )", [$pattern]),
            'mysql' => $query->whereRaw("JSON_TYPE(data) = 'OBJECT'")
                ->where(function (Builder $values) use ($pattern, $search) {
                    $values->whereRaw("JSON_SEARCH(data, 'one', ?) IS NOT NULL", [$pattern]);

                    // JSON_SEARCH only matches strings. Also match exact JSON numbers, including zero.
                    if (is_numeric($search) && json_validate($search)) {
                        $values->orWhereRaw("JSON_CONTAINS(JSON_EXTRACT(data, '$.*'), ?)", [$search]);
                    }
                }),
        };
    }

    /**
     * RelationShips
     */
    public function form()
    {
        return $this->belongsTo(Form::class);
    }

    public function storedFiles()
    {
        return $this->hasMany(FormSubmissionFile::class);
    }

    public function getVersionNestedDiffFields(): array
    {
        return ['data'];
    }
}
