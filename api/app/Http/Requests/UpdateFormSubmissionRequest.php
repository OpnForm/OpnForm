<?php

namespace App\Http\Requests;

use App\Models\Forms\FormSubmission;

/**
 * Updating a submission changes only the answers sent: the others keep their stored values.
 * Only the sent answers are validated, with conditional logic evaluated on the stored answers
 * merged with the sent ones, so an answer left out cannot fail validation. No captcha is asked
 * for: the update comes from a signed-in member of the form's team, not from a respondent.
 */
class UpdateFormSubmissionRequest extends AnswerFormRequest
{
    /** The request's keys that are not answers to the form's fields and are still validated. */
    private const array DETAILS = ['completion_time', 'submission_id', 'tracking_parameters'];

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

    /** Whether the submission is a draft (a partial submission), which the update completes. */
    private function completesDraft(): bool
    {
        return $this->submission()->status === FormSubmission::STATUS_PARTIAL;
    }

    protected function prepareForValidation(): void
    {
        // An update is never itself partial: it completes the submission
        $this->getInputSource()->remove('is_partial');
        parent::prepareForValidation();
    }

    /**
     * A draft is completed by the update, so it is checked whole, its stored answers with the sent
     * ones, as a new submission would be: a required answer it still lacks refuses the update.
     */
    public function validationData(): array
    {
        return $this->completesDraft()
            ? array_merge($this->keptAnswers(), $this->all())
            : $this->all();
    }

    public function rules(): array
    {
        $rules = parent::rules();
        $fieldIds = collect($this->form->properties)->pluck('id')->all();
        $sent = array_keys($this->all());

        return array_filter($rules, function ($key) use ($fieldIds, $sent): bool {
            $fieldId = explode('.', $key, 2)[0];
            if (!in_array($fieldId, $fieldIds, true)) {
                // The submission's own details; the captcha's response is left out.
                return in_array($fieldId, self::DETAILS, true);
            }

            return $this->completesDraft() || in_array($fieldId, $sent, true);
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
