<?php

namespace App\Http\Requests;

use App\Models\Forms\FormSubmission;

/**
 * Updating a submission changes only the answers sent: the others keep their stored values.
 * Only the sent answers are validated, with conditional logic evaluated on the stored answers
 * merged with the sent ones, so an answer left out cannot fail validation.
 */
class UpdateFormSubmissionRequest extends AnswerFormRequest
{
    private ?FormSubmission $submission = null;

    public function submission(): FormSubmission
    {
        return $this->submission ??= $this->form->submissions()
            ->where('id', $this->route('submission_id'))
            ->firstOrFail();
    }

    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->submission()) ?? false;
    }

    public function rules()
    {
        $rules = parent::rules();
        $fieldIds = collect($this->form->properties)->pluck('id')->all();
        $sent = array_keys($this->all());

        return array_filter($rules, function ($key) use ($fieldIds, $sent) {
            $fieldId = explode('.', $key, 2)[0];

            return !in_array($fieldId, $fieldIds, true) || in_array($fieldId, $sent, true);
        }, ARRAY_FILTER_USE_KEY);
    }

    /**
     * The submission's stored answers to the form's fields that were not sent, and its completion
     * time if none was sent, for the update to keep.
     */
    public function keptAnswers(): array
    {
        $fieldIds = collect($this->form->properties)->pluck('id')->all();
        $kept = array_diff_key(
            array_intersect_key($this->submission()->data ?? [], array_flip($fieldIds)),
            $this->all()
        );
        if (!$this->has('completion_time')) {
            $kept['completion_time'] = $this->submission()->completion_time;
        }

        return $kept;
    }

    protected function answersForLogic(): array
    {
        return array_merge($this->submission()->data ?? [], parent::answersForLogic());
    }
}
