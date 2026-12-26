<?php

declare(strict_types=1);

namespace App\Events\Models;

use App\Models\Forms\FormSubmission;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class FormSubmissionDeleting
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public FormSubmission $submission)
    {
    }
}
