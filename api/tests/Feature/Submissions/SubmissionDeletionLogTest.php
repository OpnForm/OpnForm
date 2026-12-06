<?php

use App\Models\Forms\FormSubmission;
use App\Models\Forms\FormSubmissionDeletion;
use App\Service\Forms\DeleteFormSubmission;
use App\Service\Forms\SubmissionRetentionService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

afterEach(function () {
    Carbon::setTestNow();
});

function deletionLogForm($test, array $attributes = [])
{
    $user = $test->actingAsUser();
    $workspace = $test->createUserWorkspace($user);

    return $test->createForm($user, $workspace, $attributes);
}

it('records a submission deleted by the team, without its data', function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-06 10:00:00'));
    $form = deletionLogForm($this);
    $submission = $form->submissions()->create(['data' => ['secret' => 'answer'], 'status' => FormSubmission::STATUS_COMPLETED]);

    $this->deleteJson(route('open.forms.submissions.destroy', ['form' => $form, 'submission_id' => $submission->id]))
        ->assertSuccessful();

    $deletion = FormSubmissionDeletion::sole();
    expect($deletion->only(['form_id', 'submission_id', 'status']))->toBe([
        'form_id' => $form->id,
        'submission_id' => $submission->id,
        'status' => FormSubmission::STATUS_COMPLETED,
    ])
        ->and($deletion->deleted_at->format('Y-m-d H:i:s'))->toBe('2026-12-06 10:00:00')
        ->and(array_keys($deletion->getAttributes()))->toEqualCanonicalizing(['id', 'form_id', 'submission_id', 'status', 'deleted_at']);
});

it('records every submission of a multi-delete', function () {
    $form = deletionLogForm($this);
    $ids = collect(range(1, 3))->map(fn () => $form->submissions()->create(['data' => [], 'status' => FormSubmission::STATUS_COMPLETED])->id);

    $this->postJson(route('open.forms.submissions.destroy-multi', $form), ['submissionIds' => $ids->all()])
        ->assertSuccessful();

    expect(FormSubmissionDeletion::orderBy('submission_id')->pluck('submission_id')->all())->toBe($ids->all());
});

it('records completed and partial submissions deleted by retention', function () {
    $now = CarbonImmutable::parse('2026-07-20 12:00:00');
    $form = deletionLogForm($this, ['submission_retention_value' => 3, 'submission_retention_unit' => 'day']);
    $completed = $form->submissions()->create(['data' => [], 'status' => FormSubmission::STATUS_COMPLETED]);
    $partial = $form->submissions()->create(['data' => [], 'status' => FormSubmission::STATUS_PARTIAL]);
    $kept = $form->submissions()->create(['data' => [], 'status' => FormSubmission::STATUS_COMPLETED]);
    FormSubmission::whereKey([$completed->id, $partial->id])->update(['updated_at' => $now->subDays(4)]);
    FormSubmission::whereKey($kept->id)->update(['updated_at' => $now->subDay()]);

    expect(app(SubmissionRetentionService::class)->purge($form, $now))->toBe(2);

    expect(FormSubmissionDeletion::orderBy('submission_id')->get(['submission_id', 'status'])->toArray())->toBe([
        ['submission_id' => $completed->id, 'status' => FormSubmission::STATUS_COMPLETED],
        ['submission_id' => $partial->id, 'status' => FormSubmission::STATUS_PARTIAL],
    ]);
});

it('records nothing when nothing is deleted', function () {
    $form = deletionLogForm($this);
    $otherForm = $this->createForm(auth()->user(), $form->workspace);
    $submission = $otherForm->submissions()->create(['data' => [], 'status' => FormSubmission::STATUS_COMPLETED]);

    expect(app(DeleteFormSubmission::class)->execute($form, $submission->id))->toBeFalse()
        ->and(app(DeleteFormSubmission::class)->execute($form, 999999))->toBeFalse()
        ->and(FormSubmissionDeletion::count())->toBe(0);
});

it('records nothing when the deletion is rolled back', function () {
    $form = deletionLogForm($this);
    $submission = $form->submissions()->create(['data' => [], 'status' => FormSubmission::STATUS_COMPLETED]);

    try {
        DB::transaction(function () use ($form, $submission) {
            app(DeleteFormSubmission::class)->execute($form, $submission->id, invalidateCaches: false);
            throw new RuntimeException('rolled back');
        });
    } catch (RuntimeException) {
    }

    expect(FormSubmission::whereKey($submission->id)->exists())->toBeTrue()
        ->and(FormSubmissionDeletion::count())->toBe(0);
});

it('forgets deletions older than the retention period', function (?int $configured, int $keptDays) {
    if ($configured !== null) {
        config(['opnform.submission_deletions.retention_days' => $configured]);
    }
    $now = CarbonImmutable::parse('2026-12-06 12:00:00');
    Carbon::setTestNow($now);
    $old = FormSubmissionDeletion::create(['form_id' => 1, 'submission_id' => 1, 'status' => 'completed', 'deleted_at' => $now->subDays($keptDays)->subSecond()]);
    $edge = FormSubmissionDeletion::create(['form_id' => 1, 'submission_id' => 2, 'status' => 'completed', 'deleted_at' => $now->subDays($keptDays)]);
    $recent = FormSubmissionDeletion::create(['form_id' => 1, 'submission_id' => 3, 'status' => 'partial', 'deleted_at' => $now->subDay()]);

    Artisan::call('forms:submission-deletions-cleanup');

    expect(FormSubmissionDeletion::pluck('id')->all())->toEqualCanonicalizing([$edge->id, $recent->id]);
})->with([
    'default of 90 days' => [null, 90],
    'configured 30 days' => [30, 30],
]);

it('runs the cleanup daily', function () {
    $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
        ->filter(fn ($event) => str_contains($event->command ?? '', 'forms:submission-deletions-cleanup'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('0 0 * * *');
});
