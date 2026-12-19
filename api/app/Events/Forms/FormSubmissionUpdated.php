<?php

namespace App\Events\Forms;

use App\Models\Forms\Form;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A form owner changed a submission's answers (in the submissions table or through the API).
 * Unlike FormSubmitted, it does not run the form's integrations.
 */
class FormSubmissionUpdated
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public Form $form, public int $submissionId)
    {
    }
}
