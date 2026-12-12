<?php

use App\Events\Forms\FormSubmitted;
use App\Listeners\Forms\NotifyFormSubmission;
use App\Mail\Forms\FormIntegrationsEventCreationConfirmationMail;
use App\Models\OAuthProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->user = $this->actingAsBusinessUser();
    $this->form = $this->createForm($this->user, $this->createUserWorkspace($this->user));
});

it('records the HTTP outcome without exposing the response body or request URL', function ($integrationName, $httpStatus, $eventStatus) {
    config(['services.telegram.bot_token' => 'synthetic-bot-token']);
    $url = $integrationName === 'webhook'
        ? 'https://example.com/synthetic-webhook-secret'
        : 'https://api.telegram.org/botsynthetic-bot-token/sendMessage';
    Http::fake([
        $url => fn () => $httpStatus === null
            ? throw new ConnectionException("Could not reach {$url}")
            : Http::response($httpStatus === 204 ? '' : ['description' => 'synthetic-response-secret'], $httpStatus),
    ]);
    Log::spy();

    $provider = $integrationName === 'telegram' ? OAuthProvider::factory()->for($this->user)->create([
        'provider' => 'telegram',
        'provider_user_id' => '12345',
    ]) : null;
    $integration = $this->form->integrations()->createQuietly([
        'integration_id' => $integrationName,
        'status' => 'active',
        'oauth_id' => $provider?->id,
        'data' => $integrationName === 'webhook' ? ['webhook_url' => $url] : [],
    ]);

    (new NotifyFormSubmission())->handle(new FormSubmitted($this->form, ['submission_id' => 42]));

    $event = $integration->events()->sole();
    expect($event->status)->toBe($eventStatus)
        ->and(data_get($event->data, 'status'))->toBe($httpStatus)
        ->and(data_get($event->data, 'submission_id'))->toBe(42)
        ->and(json_encode($event->data))->not->toContain('synthetic-response-secret', $url);

    if ($eventStatus === 'error') {
        $message = $httpStatus === null
            ? 'The integration endpoint could not be reached or timed out.'
            : 'The integration endpoint returned a non-success HTTP status.';
        expect($event->data->message)->toBe($message);
        Log::shouldHaveReceived('error')->with('Integration failed', Mockery::on(
            fn (array $context) => $context['message'] === $message
                && !str_contains(json_encode($context), 'synthetic-')
        ))->once();

        (new FormIntegrationsEventCreationConfirmationMail($event))->assertSeeInHtml($message)
            ->assertDontSeeInHtml('synthetic-response-secret')
            ->assertDontSeeInHtml($url);
    }
    if ($httpStatus !== null) {
        Http::assertSentCount(1);
    }
})->with([
    'webhook accepted' => ['webhook', 204, 'success'],
    'webhook redirect' => ['webhook', 302, 'error'],
    'webhook rejection' => ['webhook', 422, 'error'],
    'webhook server error' => ['webhook', 503, 'error'],
    'webhook connection failure' => ['webhook', null, 'error'],
    'Telegram accepted' => ['telegram', 200, 'success'],
    'Telegram redirect' => ['telegram', 302, 'error'],
    'Telegram rejection' => ['telegram', 400, 'error'],
    'Telegram connection failure' => ['telegram', null, 'error'],
]);

it('records why a configured integration was skipped without sending a request', function ($integrationName, $token, $reason) {
    Http::fake();
    config(['services.telegram.bot_token' => $token]);

    $integration = $this->form->integrations()->createQuietly([
        'integration_id' => $integrationName,
        'status' => 'active',
        'data' => [],
    ]);

    (new NotifyFormSubmission())->handle(new FormSubmitted($this->form, ['submission_id' => 42]));

    $event = $integration->events()->sole();
    expect($event->status)->toBe('skipped')
        ->and($event->data->message)->toBe($reason . ' No request was sent.')
        ->and($event->data->submission_id)->toBe(42);
    Http::assertNothingSent();
})->with([
    'missing webhook URL' => ['webhook', null, 'Webhook URL is missing.'],
    'missing Telegram bot token' => ['telegram', null, 'Telegram bot token is missing.'],
    'missing Telegram chat' => ['telegram', 'synthetic-bot-token', 'Telegram chat is missing.'],
]);

it('allows retrying a failed edit even if the original submission was delivered', function () {
    Http::fake(['https://example.com/*' => Http::sequence()->push('', 204)->push('', 503)->push('', 204)]);
    $form = $this->createForm($this->user, $this->createUserWorkspace($this->user), ['editable_submissions' => true]);
    $integration = $form->integrations()->createQuietly([
        'integration_id' => 'webhook',
        'status' => 'active',
        'data' => ['webhook_url' => 'https://example.com/webhook'],
    ]);
    $answerUrl = route('forms.answer', $form);
    $answer = $this->generateFormSubmissionData($form);
    $submissionId = $this->postJson($answerUrl, $answer)->assertSuccessful()->json('submission_id');

    $answer[array_key_first($answer)] = 'Edited answer';
    $this->postJson($answerUrl, $answer + ['submission_id' => $submissionId])->assertSuccessful();

    $failedEdit = $integration->events()->where('status', 'error')->sole();
    $this->postJson(route('open.forms.integrations.events.retry', [$form, $integration, $failedEdit]))
        ->assertSuccessful()
        ->assertJsonPath('event.status', 'Success')
        ->assertJsonPath('event.data.status', 204)
        ->assertJsonPath('event.data.retry_of', $failedEdit->id);

    Http::assertSentCount(3);
    $requests = Http::recorded();
    expect($requests[0][0]->data()['data'])->not->toBe($requests[1][0]->data()['data'])
        ->and($requests[2][0]->data()['data'])->toBe($requests[1][0]->data()['data']);
});

it('redacts legacy diagnostics in the event history and queued error mail', function ($integrationName, $httpStatus) {
    $integration = $this->form->integrations()->createQuietly([
        'integration_id' => $integrationName,
        'status' => 'active',
        'data' => [],
    ]);
    $event = $integration->events()->createQuietly([
        'status' => 'error',
        'data' => [
            'submission_id' => 42,
            'retry_of' => 17,
            'status' => $httpStatus,
            'message' => 'Request failed at https://example.com/synthetic-secret',
            'response' => ['body' => 'synthetic-response-secret'],
        ],
    ]);
    $message = $httpStatus === null
        ? 'The integration failed before delivery could be confirmed.'
        : 'The integration endpoint returned a non-success HTTP status.';

    $this->getJson(route('open.forms.integrations.events', [$this->form, $integration]))
        ->assertSuccessful()
        ->assertJsonPath('0.data.submission_id', 42)
        ->assertJsonPath('0.data.retry_of', 17)
        ->assertJsonPath('0.data.status', $httpStatus)
        ->assertJsonPath('0.data.message', $message)
        ->assertJsonMissingPath('0.data.response')
        ->assertDontSee('synthetic-secret')
        ->assertDontSee('synthetic-response-secret');

    $mail = unserialize(serialize(new FormIntegrationsEventCreationConfirmationMail($event)));
    $mail->assertSeeInHtml($message)
        ->assertDontSeeInHtml('synthetic-secret')
        ->assertDontSeeInHtml('synthetic-response-secret');
})->with([
    'legacy webhook HTTP failure' => ['webhook', 422],
    'legacy webhook network failure' => ['webhook', null],
    'legacy Telegram failure' => ['telegram', 400],
]);

it('redacts legacy response bodies when a webhook outcome could not be recorded', function () {
    $integration = $this->form->integrations()->createQuietly([
        'integration_id' => 'webhook',
        'status' => 'active',
        'data' => [],
    ]);
    $integration->events()->createQuietly([
        'status' => 'unknown',
        'data' => [
            'submission_id' => 42,
            'status' => 503,
            'response' => ['body' => 'synthetic-response-secret'],
        ],
    ]);

    $this->getJson(route('open.forms.integrations.events', [$this->form, $integration]))
        ->assertSuccessful()
        ->assertJsonPath('0.status', 'Unknown')
        ->assertJsonPath('0.data.status', 503)
        ->assertJsonPath('0.data.message', 'The integration outcome could not be recorded. Check the destination before sending again.')
        ->assertJsonPath('0.can_retry', false)
        ->assertJsonMissingPath('0.data.response')
        ->assertDontSee('synthetic-response-secret');
});
