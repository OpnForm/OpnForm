<?php

namespace App\Events\Models;

use App\Models\Forms\FormSubmission;
use Illuminate\Foundation\Events\Dispatchable;

class FormSubmissionDeleted
{
    use Dispatchable;

    public function __construct(public FormSubmission $submission)
    {
    }
}
