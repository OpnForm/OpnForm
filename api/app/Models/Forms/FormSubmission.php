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

    public function scopeSearchValues(Builder $query, Form $form, ?string $search): Builder
    {
        if ($search === null || $search === '') {
            return $query;
        }

        $pattern = "%{$search}%";
        $maxLength = self::numericFieldPrefixLength($form);

        return match ($query->getConnection()->getDriverName()) {
            // Guard each function input, including during pagination counts.
            'pgsql' => $query->where(function (Builder $roots) use ($pattern, $maxLength) {
                $roots->whereRaw("EXISTS (
                    SELECT 1 FROM jsonb_each_text(
                        CASE WHEN jsonb_typeof(data) = 'object' THEN data ELSE '{}'::jsonb END
                    ) AS answer
                    WHERE answer.value ILIKE ?
                )", [$pattern]);

                if ($maxLength > 0) {
                    $roots->orWhereRaw("EXISTS (
                        SELECT 1 FROM jsonb_array_elements_text(
                            CASE WHEN jsonb_typeof(data) = 'array' THEN
                                CASE WHEN jsonb_array_length(data) <= ? THEN data END
                            END
                        ) AS answer
                        WHERE answer.value ILIKE ?
                    )", [$maxLength, $pattern]);
                }
            }),
            'sqlite' => $query->whereRaw("(
                json_type(data) = 'object' OR (json_type(data) = 'array' AND json_array_length(data) <= ?)
            ) AND EXISTS (
                SELECT 1 FROM json_each(data) AS answer
                WHERE CASE WHEN answer.type IN ('true', 'false') THEN answer.type
                           ELSE CAST(answer.value AS TEXT) END LIKE ?
            )", [$maxLength, $pattern]),
            'mysql' => $query->whereRaw("(
                JSON_TYPE(data) = 'OBJECT' OR (JSON_TYPE(data) = 'ARRAY' AND JSON_LENGTH(data) <= ?)
            )", [$maxLength])
                ->where(function (Builder $values) use ($pattern, $search) {
                    $values->whereRaw("JSON_SEARCH(data, 'one', ?) IS NOT NULL", [$pattern]);

                    // JSON_SEARCH skips numbers. Match substrings of numeric answers, never field IDs.
                    if (is_numeric($search)) {
                        $values->orWhereRaw("EXISTS (
                            SELECT 1 FROM JSON_TABLE(
                                IF(JSON_TYPE(data) = 'OBJECT', JSON_EXTRACT(data, '$.*'), data),
                                '$[*]' COLUMNS (val JSON PATH '$')
                            ) AS answer
                            WHERE JSON_TYPE(answer.val) IN ('INTEGER', 'DOUBLE', 'DECIMAL')
                              AND JSON_UNQUOTE(answer.val) LIKE ?
                        )", [$pattern]);
                    }
                }),
        };
    }

    // PHP encodes answers as a list only when their field IDs are 0, 1, ... without gaps.
    // Include removed fields so historical submissions remain searchable.
    private static function numericFieldPrefixLength(Form $form): int
    {
        $ids = collect($form->properties)
            ->concat($form->removed_properties ?? [])
            ->filter(fn ($field) => isset($field['id'], $field['type']) && !str_starts_with($field['type'], 'nf-'))
            ->pluck('id')
            ->flip();

        $length = 0;
        while ($ids->has($length)) {
            $length++;
        }

        return $length;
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
