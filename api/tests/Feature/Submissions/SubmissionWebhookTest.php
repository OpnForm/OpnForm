<?php

use App\Jobs\Form\SendSubmissionWebhookJob;
use App\Models\Forms\FormSubmission;
use App\Service\Forms\SubmissionRetentionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

const SUBMISSION_WEBHOOK_URL = 'http://registrations.internal/opnform';
const SUBMISSION_WEBHOOK_SECRET = 'a-long-enough-secret';

beforeEach(function () {
    config([
        'opnform.webhooks.submissions.url' => SUBMISSION_WEBHOOK_URL,
        'opnform.webhooks.submissions.secret' => SUBMISSION_WEBHOOK_SECRET,
    ]);
});

// The first fake that matches a URL wins, so each test fakes the endpoint once.
function fakeSubmissionWebhook(int $status = 204): void
{
    Http::fake([SUBMISSION_WEBHOOK_URL => Http::response('', $status)]);
}

function sentSubmissionWebhooks(): array
{
    return collect(Http::recorded())
        ->map(fn ($pair) => $pair[0])
        ->filter(fn (Request $request) => $request->url() === SUBMISSION_WEBHOOK_URL)
        ->map(fn (Request $request) => json_decode($request->body(), true))
        ->values()
        ->all();
}

function submitWebhookForm($test, $form, array $data = []): array
{
    $formData = $test->generateFormSubmissionData($form, ['text' => 'John']);
    $test->postJson(route('forms.answer', $form->slug), array_merge($formData, $data))
        ->assertSuccessful();

    return $formData;
}

it('announces a completed submission, signed, with ids but no answers', function () {
    fakeSubmissionWebhook();
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace);

    submitWebhookForm($this, $form);

    $submission = $form->submissions()->first();
    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) use ($form, $submission) {
        $body = json_decode($request->body(), true);

        return $request->url() === SUBMISSION_WEBHOOK_URL
            && $request->method() === 'POST'
            && $request->hasHeader('Content-Type', 'application/json')
            && $request->header('X-Webhook-Signature')[0] === 'sha256=' . hash_hmac('sha256', $request->body(), SUBMISSION_WEBHOOK_SECRET)
            && array_keys($body) === ['id', 'event', 'occurred_at', 'workspace_id', 'form_id', 'form_slug', 'submission_id']
            && $body['event'] === 'submission.completed'
            && $body['workspace_id'] === $form->workspace_id
            && $body['form_id'] === $form->id
            && $body['form_slug'] === $form->slug
            && $body['submission_id'] === $submission->id
            && CarbonImmutable::parse($body['occurred_at'])->isToday();
    });
});

it('announces a team edit of a completed submission as updated', function () {
    fakeSubmissionWebhook();
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace);
    $formData = submitWebhookForm($this, $form);
    $submission = $form->submissions()->first();

    $formData[array_key_first($formData)] = 'Updated text';
    $this->putJson(route('open.forms.submissions.update', ['form' => $form, 'submission_id' => $submission->id]), $formData)
        ->assertSuccessful();

    $events = sentSubmissionWebhooks();
    expect(array_column($events, 'event'))->toBe(['submission.completed', 'submission.updated'])
        ->and($events[1]['submission_id'])->toBe($submission->id)
        ->and($events[1]['id'])->not->toBe($events[0]['id']);
});

it('does not announce partial saves, and announces the partial submission once it is finished', function () {
    fakeSubmissionWebhook();
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, ['enable_partial_submissions' => true]);

    $formData = $this->generateFormSubmissionData($form, ['text' => 'Draft']);
    $hash = $this->postJson(route('forms.answer', $form->slug), array_merge($formData, ['is_partial' => true]))
        ->assertSuccessful()
        ->json('submission_hash');
    $this->postJson(route('forms.answer', $form->slug), array_merge($formData, ['is_partial' => true, 'submission_hash' => $hash]))
        ->assertSuccessful();
    expect(sentSubmissionWebhooks())->toBe([]);

    $this->postJson(route('forms.answer', $form->slug), array_merge($formData, ['submission_hash' => $hash]))
        ->assertSuccessful();

    $submission = FormSubmission::sole();
    expect($submission->status)->toBe(FormSubmission::STATUS_COMPLETED);
    $events = sentSubmissionWebhooks();
    expect(array_column($events, 'event'))->toBe(['submission.completed'])
        ->and($events[0]['submission_id'])->toBe($submission->id);
});

it('announces a completed submission deleted by the team', function () {
    fakeSubmissionWebhook();
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace);
    submitWebhookForm($this, $form);
    $submission = $form->submissions()->first();

    $this->deleteJson(route('open.forms.submissions.destroy', ['form' => $form, 'submission_id' => $submission->id]))
        ->assertSuccessful();

    $events = sentSubmissionWebhooks();
    expect(array_column($events, 'event'))->toBe(['submission.completed', 'submission.deleted'])
        ->and($events[1]['submission_id'])->toBe($submission->id)
        ->and($events[1]['form_id'])->toBe($form->id);
});

it('announces completed submissions deleted by retention, but not deleted partial ones', function () {
    fakeSubmissionWebhook();
    $now = CarbonImmutable::parse('2026-07-20 12:00:00');
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'submission_retention_value' => 3,
        'submission_retention_unit' => 'day',
    ]);
    $completed = $form->submissions()->create(['data' => [], 'status' => FormSubmission::STATUS_COMPLETED]);
    $partial = $form->submissions()->create(['data' => [], 'status' => FormSubmission::STATUS_PARTIAL]);
    FormSubmission::query()->update(['updated_at' => $now->subDays(4)]);
    $before = count(sentSubmissionWebhooks());

    expect(app(SubmissionRetentionService::class)->purge($form, $now))->toBe(2);

    $events = array_slice(sentSubmissionWebhooks(), $before);
    expect(array_column($events, 'event'))->toBe(['submission.deleted'])
        ->and($events[0]['submission_id'])->toBe($completed->id);
});

it('announces a version restore as an update, also when it takes the submission back to partial', function () {
    fakeSubmissionWebhook();
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace);
    $submission = $form->submissions()->create(['data' => ['a' => 'draft'], 'status' => FormSubmission::STATUS_PARTIAL]);
    $submission->update(['data' => ['a' => 'sent'], 'status' => FormSubmission::STATUS_COMPLETED]);
    $submission->update(['data' => ['a' => 'edited']]);
    $versions = $submission->versions()->orderBy('version_id')->get();
    $partialVersion = $versions->first(fn ($version) => $version->getModel()->status === FormSubmission::STATUS_PARTIAL);
    $completedVersion = $versions->first(fn ($version) => $version->getModel()->data === ['a' => 'sent']);

    $completedVersion->revert();
    $partialVersion->revert();

    expect($submission->fresh()->status)->toBe(FormSubmission::STATUS_PARTIAL)
        ->and(array_column(sentSubmissionWebhooks(), 'event'))->toBe([
            'submission.completed',
            'submission.updated',
            'submission.updated',
            'submission.updated',
        ]);
});

it('sends nothing when no submission webhook is set', function () {
    fakeSubmissionWebhook();
    config(['opnform.webhooks.submissions.url' => null]);
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace);

    submitWebhookForm($this, $form);

    Http::assertNothingSent();
});

it('sends unsigned requests when no secret is set', function () {
    fakeSubmissionWebhook();
    config(['opnform.webhooks.submissions.secret' => null]);
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace);

    submitWebhookForm($this, $form);

    Http::assertSent(fn (Request $request) => !$request->hasHeader('X-Webhook-Signature'));
});

it('keeps the submission when the webhook fails', function () {
    fakeSubmissionWebhook(500);
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace);

    submitWebhookForm($this, $form);

    expect($form->submissions()->count())->toBe(1);
    Http::assertSentCount(1);
});

it('queues the request, to retry a failed one with backoff', function () {
    fakeSubmissionWebhook();
    Queue::fake([SendSubmissionWebhookJob::class]);
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace);

    submitWebhookForm($this, $form);

    Queue::assertPushed(SendSubmissionWebhookJob::class, function (SendSubmissionWebhookJob $job) {
        return $job->tries === 5
            && $job->backoff() === [10, 60, 300, 900]
            && $job->payload['event'] === 'submission.completed';
    });
    Http::assertNothingSent();
});

it('queues nothing for a change whose transaction rolls back', function () {
    fakeSubmissionWebhook();
    Queue::fake([SendSubmissionWebhookJob::class]);
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace);

    try {
        DB::transaction(function () use ($form) {
            $form->submissions()->create(['data' => [], 'status' => FormSubmission::STATUS_COMPLETED]);
            throw new RuntimeException('rolled back');
        });
    } catch (RuntimeException) {
    }

    expect($form->submissions()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('does not follow a redirect, so the queue retries it', function () {
    fakeSubmissionWebhook(302);

    (new SendSubmissionWebhookJob(['event' => 'submission.updated']))->handle();
})->throws(\Illuminate\Http\Client\RequestException::class);

it('throws on a failed request, so the queue retries it', function () {
    fakeSubmissionWebhook(503);

    (new SendSubmissionWebhookJob(['event' => 'submission.updated']))->handle();
})->throws(\Illuminate\Http\Client\RequestException::class);
