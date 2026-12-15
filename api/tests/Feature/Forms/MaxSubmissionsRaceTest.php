<?php

use App\Jobs\Form\StoreFormSubmissionJob;
use App\Models\Forms\FormSubmission;
use App\Service\Forms\FormSubmissionProcessor;

/** A form with 2 places, whose cached count still says 0 while the 2 places are taken. */
function fullFormWithStaleCount($test, array $data = []): array
{
    $user = $test->actingAsUser();
    $workspace = $test->createUserWorkspace($user);
    $form = $test->createForm($user, $workspace, ['max_submissions_count' => 2, ...$data]);
    expect($form->submissions_count)->toBe(0);

    // Stored without events, as by requests running at the same time: the cache is not cleared.
    FormSubmission::withoutEvents(function () use ($form): void {
        foreach (range(1, 2) as $i) {
            $form->submissions()->create(['data' => [], 'status' => FormSubmission::STATUS_COMPLETED]);
        }
    });

    return [$user, $form];
}

it('refuses a submission over the limit even when the count checked first is out of date', function (): void {
    [, $form] = fullFormWithStaleCount($this);
    expect($form->fresh()->max_number_of_submissions_reached)->toBeFalse();

    $this->postJson(route('forms.answer', $form->slug), $this->generateFormSubmissionData($form))
        ->assertStatus(403)
        ->assertJson(['message' => 'This form has reached its maximum number of submissions.']);

    expect($form->submissions()->count())->toBe(2);
});

it('refuses to complete a partial submission over the limit', function (): void {
    [, $form] = fullFormWithStaleCount($this);
    $partial = FormSubmission::withoutEvents(fn (): \App\Models\Forms\FormSubmission => $form->submissions()->create(['data' => [], 'status' => FormSubmission::STATUS_PARTIAL]));

    $job = new StoreFormSubmissionJob($form, ['submission_id' => $partial->id]);
    expect(fn (): mixed => $job->handle())->toThrow(App\Exceptions\MaxSubmissionsReachedException::class);

    expect($partial->fresh()->status)->toBe(FormSubmission::STATUS_PARTIAL);
});

it('still saves partial submissions, edits of completed ones and the team\'s edits when the form is full', function (): void {
    [, $form] = fullFormWithStaleCount($this);
    $completed = $form->submissions()->first();
    $partial = FormSubmission::withoutEvents(fn (): \App\Models\Forms\FormSubmission => $form->submissions()->create(['data' => [], 'status' => FormSubmission::STATUS_PARTIAL]));

    (new StoreFormSubmissionJob($form, ['is_partial' => true, 'submission_id' => $partial->id]))->handle();
    (new StoreFormSubmissionJob($form, ['submission_id' => $completed->id]))->handle();
    $teamEdit = new StoreFormSubmissionJob($form, ['submission_id' => $partial->id]);
    $teamEdit->allowCompletedUpdate = true;
    $teamEdit->handle();

    expect($partial->fresh()->status)->toBe(FormSubmission::STATUS_COMPLETED)
        ->and($form->submissions()->where('status', FormSubmission::STATUS_COMPLETED)->count())->toBe(3);
});

it('stores a form with a limit right away instead of queueing it, so the respondent is told when it is full', function (): void {
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $processor = app(FormSubmissionProcessor::class);

    expect($processor->shouldProcessSynchronously($this->createForm($user, $workspace, ['max_submissions_count' => 5])))->toBeTrue()
        ->and($processor->shouldProcessSynchronously($this->createForm($user, $workspace)))->toBeFalse();
});

it('saves a submission already queued over the limit, as its respondent was told it was saved', function (): void {
    [, $form] = fullFormWithStaleCount($this);

    $job = (new StoreFormSubmissionJob($form, []))->withFakeQueueInteractions();
    $job->handle();

    expect($form->submissions()->count())->toBe(3);
});

it('refuses a submission over the limit run while the respondent waits, such as with dispatchSync', function (): void {
    [, $form] = fullFormWithStaleCount($this);

    expect(fn (): mixed => StoreFormSubmissionJob::dispatchSync($form, []))->toThrow(\App\Exceptions\MaxSubmissionsReachedException::class);
    expect($form->submissions()->count())->toBe(2);
});

it('counts against the limit as it is when the submission is stored', function (): void {
    [, $form] = fullFormWithStaleCount($this, ['max_submissions_count' => 3]);
    $stale = $form->fresh();
    $form->update(['max_submissions_count' => 2]);

    expect(fn (): mixed => (new StoreFormSubmissionJob($stale, []))->handle())->toThrow(\App\Exceptions\MaxSubmissionsReachedException::class);
    expect($form->submissions()->count())->toBe(2);
});
