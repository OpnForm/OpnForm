<?php

use App\Models\Forms\FormSubmission;
use App\Models\Forms\FormSubmissionDeletion;
use App\Service\Forms\DeleteFormSubmission;
use Carbon\Carbon;
use Laravel\Sanctum\Sanctum;

afterEach(function () {
    Carbon::setTestNow();
});

function changesForm($test)
{
    $user = $test->createUser();
    $workspace = $test->createUserWorkspace($user);
    $form = $test->createForm($user, $workspace);
    Sanctum::actingAs($user, ['forms-read']);

    return $form;
}

function changedSubmission($form, string $at, string $status = FormSubmission::STATUS_COMPLETED, array $data = []): FormSubmission
{
    $submission = $form->submissions()->create(['data' => $data, 'status' => $status]);
    FormSubmission::whereKey($submission->id)->update(['updated_at' => $at, 'created_at' => $at]);

    return $submission->fresh();
}

function deletedSubmission($form, string $at, int $submissionId, string $status = FormSubmission::STATUS_COMPLETED): FormSubmissionDeletion
{
    return FormSubmissionDeletion::create(['form_id' => $form->id, 'submission_id' => $submissionId, 'status' => $status, 'deleted_at' => $at]);
}

function readChanges($test, $form, array $query = [], int $status = 200)
{
    return $test->getJson(route('open.forms.submissions.changes', ['form' => $form, ...$query]))->assertStatus($status)->json();
}

/** Every page from the cursor on, as [type:id] keys, and the cursor to go on from. */
function readAllChanges($test, $form, ?string $cursor = null, int $limit = 100): array
{
    $keys = [];
    do {
        $page = readChanges($test, $form, array_filter(['cursor' => $cursor, 'limit' => $limit]));
        foreach ($page['data'] as $item) {
            $keys[] = $item['type'] . ':' . $item['id'];
        }
        $cursor = $page['next_cursor'];
    } while ($page['has_more']);

    return [$keys, $cursor];
}

it('lists submissions and deletions in the order they last changed, with the submission and its update time', function () {
    Carbon::setTestNow('2026-12-06 12:00:00');
    $form = changesForm($this);
    $edited = changedSubmission($form, '2026-12-01 09:00:00', data: ['a' => 'x']);
    $newer = changedSubmission($form, '2026-12-01 08:00:00');
    FormSubmission::whereKey($edited->id)->update(['updated_at' => '2026-12-02 10:00:00']);
    deletedSubmission($form, '2026-12-06 11:59:30', 999);

    $page = readChanges($this, $form);

    expect(array_map(fn ($item) => [$item['type'], $item['id']], $page['data']))->toBe([
        ['submission', $newer->id],
        ['submission', $edited->id],
        ['deleted', 999],
    ])
        ->and($page['data'][1])->toMatchArray([
            'status' => 'completed',
            'form_id' => $form->id,
            'updated_at' => '2026-12-02T10:00:00Z',
        ])
        ->and($page['data'][1]['data'])->toMatchArray(['a' => 'x'])
        ->and($page['data'][2])->toBe([
            'type' => 'deleted',
            'id' => 999,
            'form_id' => $form->id,
            'status' => 'completed',
            'deleted_at' => '2026-12-06T11:59:30Z',
        ])
        ->and($page['has_more'])->toBeFalse()
        ->and($page['next_cursor'])->toBeString();
});

it('pages through submissions that changed in the same second without missing or repeating one', function () {
    Carbon::setTestNow('2026-12-06 12:00:00');
    $form = changesForm($this);
    $ids = collect(range(1, 5))->map(fn () => changedSubmission($form, '2026-12-06 11:59:30')->id);
    deletedSubmission($form, '2026-12-06 11:59:30', 900);
    deletedSubmission($form, '2026-12-06 11:59:30', 901);

    [$keys] = readAllChanges($this, $form, limit: 2);

    expect($keys)->toBe([...$ids->map(fn ($id) => "submission:$id")->all(), 'deleted:900', 'deleted:901']);
});

it('goes on from the cursor with what changed since, edits and deletions included', function () {
    Carbon::setTestNow('2026-12-06 12:00:00');
    $form = changesForm($this);
    $first = changedSubmission($form, '2026-12-01 09:00:00');
    $second = changedSubmission($form, '2026-12-01 10:00:00');
    [, $cursor] = readAllChanges($this, $form);

    Carbon::setTestNow('2026-12-06 13:00:00');
    $first->update(['data' => ['a' => 'edited']]);
    $third = $form->submissions()->create(['data' => [], 'status' => FormSubmission::STATUS_COMPLETED]);
    Carbon::setTestNow('2026-12-06 13:00:01');
    app(DeleteFormSubmission::class)->execute($form, $second->id);
    Carbon::setTestNow('2026-12-06 14:00:00');

    [$keys, $cursor] = readAllChanges($this, $form, $cursor);
    expect($keys)->toBe(["submission:{$first->id}", "submission:{$third->id}", "deleted:{$second->id}"]);

    [$keys] = readAllChanges($this, $form, $cursor);
    expect($keys)->toBe([]);
});

it('returns again the changes of the last minute once it reaches the end, for transactions that commit late', function () {
    Carbon::setTestNow('2026-12-06 12:00:00');
    $form = changesForm($this);
    $old = changedSubmission($form, '2026-12-06 11:58:00');
    $recent = changedSubmission($form, '2026-12-06 11:59:30');
    [$keys, $cursor] = readAllChanges($this, $form);
    expect($keys)->toBe(["submission:{$old->id}", "submission:{$recent->id}"]);

    // Saved at 11:59:40 by a transaction that only commits now.
    $late = changedSubmission($form, '2026-12-06 11:59:40');
    [$keys, $cursor] = readAllChanges($this, $form, $cursor);
    expect($keys)->toBe(["submission:{$recent->id}", "submission:{$late->id}"]);

    Carbon::setTestNow('2026-12-06 12:05:00');
    [$keys, $cursor] = readAllChanges($this, $form, $cursor);
    expect($keys)->toBe(["submission:{$recent->id}", "submission:{$late->id}"]);
    [$keys] = readAllChanges($this, $form, $cursor);
    expect($keys)->toBe([]);
});

it('lists partial submissions too, and a partial one again once it is completed', function () {
    Carbon::setTestNow('2026-12-06 12:00:00');
    $form = changesForm($this);
    $submission = changedSubmission($form, '2026-12-01 09:00:00', FormSubmission::STATUS_PARTIAL);

    $page = readChanges($this, $form);
    expect($page['data'][0])->toMatchArray(['id' => $submission->id, 'status' => 'partial']);

    Carbon::setTestNow('2026-12-06 13:00:00');
    $submission->update(['status' => FormSubmission::STATUS_COMPLETED]);
    $page = readChanges($this, $form, ['cursor' => $page['next_cursor']]);
    expect($page['data'])->toHaveCount(1)
        ->and($page['data'][0])->toMatchArray(['id' => $submission->id, 'status' => 'completed']);
});

it('only lists the form\'s own submissions and deletions', function () {
    Carbon::setTestNow('2026-12-06 12:00:00');
    $form = changesForm($this);
    $other = $this->createForm($form->creator, $form->workspace);
    changedSubmission($other, '2026-12-01 09:00:00');
    deletedSubmission($other, '2026-12-06 11:59:30', 900);
    $own = changedSubmission($form, '2026-12-01 09:00:00');

    [$keys] = readAllChanges($this, $form);

    expect($keys)->toBe(["submission:{$own->id}"]);
});

it('reads old submissions page by page, and only lists deletions from when the read began', function () {
    Carbon::setTestNow('2026-12-06 12:00:00');
    $form = changesForm($this);
    $ids = collect(range(1, 3))->map(fn ($day) => changedSubmission($form, "2026-0{$day}-01 09:00:00")->id);
    deletedSubmission($form, '2026-12-06 11:00:00', 900);
    deletedSubmission($form, '2026-12-06 11:59:30', 901);

    [$keys, $cursor] = readAllChanges($this, $form, limit: 1);
    expect($keys)->toBe([...$ids->map(fn ($id) => "submission:$id")->all(), 'deleted:901']);

    Carbon::setTestNow('2026-12-06 13:00:00');
    deletedSubmission($form, '2026-12-06 12:30:00', 902);
    [$keys] = readAllChanges($this, $form, $cursor);
    // 901 again, as it changed in the last minute before the end was reached.
    expect($keys)->toBe(['deleted:901', 'deleted:902']);
});

it('moves the cursor on when nothing changes, and refuses it once deletions it needs may have been forgotten', function () {
    Carbon::setTestNow('2026-12-06 12:00:00');
    $form = changesForm($this);
    changedSubmission($form, '2026-08-01 09:00:00');
    [, $cursor] = readAllChanges($this, $form);

    // Read regularly, the cursor stays usable however long the form stays the same
    foreach (['2027-02-01', '2027-04-30', '2027-07-25'] as $day) {
        Carbon::setTestNow("$day 12:00:00");
        $page = readChanges($this, $form, ['cursor' => $cursor]);
        expect($page['data'])->toBe([]);
        $cursor = $page['next_cursor'];
    }

    Carbon::setTestNow('2027-10-24 12:00:00');
    $this->getJson(route('open.forms.submissions.changes', ['form' => $form, 'cursor' => $cursor]))
        ->assertStatus(410)
        ->assertJson(['code' => 'cursor_expired']);
});

it('rejects a cursor it did not make', function (string $cursor) {
    $form = changesForm($this);

    $this->getJson(route('open.forms.submissions.changes', ['form' => $form, 'cursor' => $cursor]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('cursor');
})->with([
    'not base64' => ['%%%'],
    'not json' => [rtrim(base64_encode('nope'), '=')],
    'wrong shape' => [rtrim(base64_encode(json_encode(['t' => 'x', 'k' => 0, 'i' => 1])), '=')],
    'unknown kind' => [rtrim(base64_encode(json_encode(['t' => 1, 'k' => 7, 'i' => 1, 's' => 1])), '=')],
    'no start' => [rtrim(base64_encode(json_encode(['t' => 1, 'k' => 0, 'i' => 1])), '=')],
]);

it('limits a page to 100 items', function () {
    $form = changesForm($this);

    $this->getJson(route('open.forms.submissions.changes', ['form' => $form, 'limit' => 101]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('limit');
});

it('needs forms-read on a form of the token\'s owner', function () {
    $form = changesForm($this);
    $stranger = $this->createUser();

    Sanctum::actingAs($form->creator, ['forms-write']);
    $this->getJson(route('open.forms.submissions.changes', $form))->assertForbidden();

    Sanctum::actingAs($stranger, ['forms-read']);
    $this->getJson(route('open.forms.submissions.changes', $form))->assertForbidden();
});

it('does not move an older submission when it is given its identifier on the first read', function () {
    Carbon::setTestNow('2026-12-06 12:00:00');
    $form = changesForm($this);
    $submission = changedSubmission($form, '2026-12-01 09:00:00');
    expect($submission->public_id)->toBeNull();

    readChanges($this, $form);

    expect($submission->fresh()->public_id)->not->toBeNull()
        ->and($submission->fresh()->updated_at->toDateTimeString())->toBe('2026-12-01 09:00:00');
});

it('shows each submission\'s update time in the submissions list', function () {
    Carbon::setTestNow('2026-12-06 12:00:00');
    $form = changesForm($this);
    changedSubmission($form, '2026-12-01 09:00:00');

    $this->getJson(route('open.forms.submissions.index', $form))
        ->assertSuccessful()
        ->assertJsonPath('data.0.updated_at', '2026-12-01T09:00:00Z');
});
