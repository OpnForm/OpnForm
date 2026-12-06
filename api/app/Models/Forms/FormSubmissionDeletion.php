<?php

namespace App\Models\Forms;

use Illuminate\Database\Eloquent\Model;

/**
 * A deleted submission's ids, status and deletion time, kept for
 * opnform.submission_deletions.retention_days days. It holds none of the submission's data.
 */
class FormSubmissionDeletion extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'form_id',
        'submission_id',
        'status',
        'deleted_at',
    ];

    protected function casts(): array
    {
        return [
            'form_id' => 'integer',
            'submission_id' => 'integer',
            'deleted_at' => 'datetime',
        ];
    }

    public function form()
    {
        return $this->belongsTo(Form::class);
    }
}
