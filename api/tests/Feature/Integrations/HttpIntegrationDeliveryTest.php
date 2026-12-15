<?php

use App\Events\Forms\FormSubmitted;
use App\Events\Models\FormIntegrationsEventCreated;
use App\Listeners\Forms\NotifyFormSubmission;
use App\Mail\Forms\FormIntegrationsEventCreationConfirmationMail;
use App\Models\Forms\FormSubmission;
use App\Models\Integration\FormIntegration;
use App\Models\OAuthProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Mail::fake();
    config(['services.telegram.bot_token' => 'synthetic-bot-token']);
    $this->user = $this->actingAsBusinessUser();
    $this->form = $this->createForm($this->user, $this->createUserWorkspace($this->user), [
        'properties' => [['id' => 'name', 'name' => 'Name', 'type' => 'text']],
    ]);
});

function createTelegramDeliveryIntegration($user, $form, string $chatId = '12345'): FormIntegration
{
    $provider = OAuthProvider::factory()->for($user)->create([
        'provider' => 'telegram',
        'provider_user_id' => $chatId,
    ]);

    return $form->integrations()->createQuietly([
        'integration_id' => 'telegram',
        'status' => 'active',
        'oauth_id' => $provider->id,
        'data' => [],
    ]);
}

it('records the HTTP outcome without exposing the response body or request URL', function ($integrationName, $httpStatus, $eventStatus): void {
    $url = $integrationName === 'webhook'
        ? 'https://example.com/synthetic-webhook-secret'
        : 'https://api.telegram.org/botsynthetic-bot-token/sendMessage';
    $body = match ($httpStatus) {
        204 => '',
        200 => ['ok' => true, 'result' => ['message_id' => 123, 'text' => 'synthetic-response-secret']],
        default => ['ok' => false, 'description' => 'synthetic-response-secret'],
    };
    Http::fake([
        $url => fn (): \GuzzleHttp\Promise\PromiseInterface => $httpStatus === null
            ? throw new ConnectionException("Could not reach {$url}")
            : Http::response($body, $httpStatus),
    ]);
    config(['mail.default' => 'array']);
    Log::spy();

    $integration = $integrationName === 'telegram'
        ? createTelegramDeliveryIntegration($this->user, $this->form)
        : $this->form->integrations()->createQuietly([
            'integration_id' => 'webhook',
            'status' => 'active',
            'data' => ['webhook_url' => $url],
        ]);

    (new NotifyFormSubmission())->handle(new FormSubmitted($this->form, ['submission_id' => 42]));

    $event = $integration->events()->sole();
    expect($event->status)->toBe($eventStatus)
        ->and(data_get($event->data, 'status'))->toBe($httpStatus)
        ->and(data_get($event->data, 'submission_id'))->toBe(42)
        ->and(json_encode($event->data))->not->toContain('synthetic-');

    if ($eventStatus === 'error') {
        $message = $httpStatus === null
            ? 'The integration endpoint could not be reached or timed out.'
            : 'The integration endpoint returned a non-success HTTP status.';
        expect($event->data->message)->toBe($message);
        Log::shouldHaveReceived('error')->with('Integration failed', Mockery::on(
            fn (array $context): bool => $context['message'] === $message
                && !str_contains(json_encode($context), 'synthetic-')
        ))->once();

        Mail::assertQueued(FormIntegrationsEventCreationConfirmationMail::class, function ($mail) use ($message, $event): bool {
            $mail->assertSeeInHtml($message)->assertDontSeeInHtml('synthetic-');

            return $mail->formIntegrationsEvent->is($event);
        });
    } else {
        Mail::assertNotQueued(FormIntegrationsEventCreationConfirmationMail::class);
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

it('records why a configured integration was skipped without sending a request', function ($integrationName, $token, $reason): void {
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

it('allows retrying a failed edit even if the original submission was delivered', function (): void {
    Http::fake(['https://example.com/*' => Http::sequence()->push('', 204)->push('', 503)->push('', 204)]);
    $form = $this->form;
    $form->update(['editable_submissions' => true]);
    $integration = $form->integrations()->createQuietly([
        'integration_id' => 'webhook',
        'status' => 'active',
        'data' => ['webhook_url' => 'https://example.com/webhook'],
    ]);
    $answerUrl = route('forms.answer', $form);
    $answer = ['name' => 'Original answer'];
    $submissionId = $this->postJson($answerUrl, $answer)->assertSuccessful()->json('submission_id');

    $answer['name'] = 'Edited answer';
    $this->postJson($answerUrl, $answer + ['submission_id' => $submissionId])->assertSuccessful();

    $failedEdit = $integration->events()->where('status', 'error')->sole();
    $this->postJson(route('open.forms.integrations.events.retry', [$form, $integration, $failedEdit]))
        ->assertSuccessful()
        ->assertJsonPath('event.status', 'Success')
        ->assertJsonPath('event.data.status', 204)
        ->assertJsonPath('event.data.retry_of', $failedEdit->id);

    Http::assertSentCount(3);
    $requests = Http::recorded();
    expect($requests[0][0]['data']['name']['value'])->toBe('Original answer')
        ->and($requests[1][0]['data']['name']['value'])->toBe('Edited answer')
        ->and($requests[2][0]->data()['data'])->toBe($requests[1][0]->data()['data']);
});

it('redacts legacy diagnostics in the event history and queued error mail', function ($integrationName, $httpStatus): void {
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

it('redacts legacy response bodies when a webhook outcome could not be recorded', function (): void {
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

it('loads the entire history when an older event has no metadata', function (): void {
    $integration = $this->form->integrations()->createQuietly([
        'integration_id' => 'webhook',
        'status' => 'active',
    ]);
    $integration->events()->createQuietly(['status' => 'success', 'data' => []]);
    $integration->events()->createQuietly(['status' => 'success', 'data' => ['status' => 204]]);

    $this->getJson(route('open.forms.integrations.events', [$this->form, $integration]))
        ->assertOk()
        ->assertJsonCount(2)
        ->assertJsonPath('0.data.status', 204)
        ->assertJsonPath('1.data', []);
});

it('checks Telegram acknowledgement through submission, history and retry', function (): void {
    Http::fake(['https://api.telegram.org/*' => Http::sequence()
        ->push(['ok' => false, 'description' => 'synthetic-response-secret'], 200)
        ->push(['ok' => true, 'result' => ['message_id' => 42]], 200)]);
    $integration = createTelegramDeliveryIntegration($this->user, $this->form, '-12345');

    $this->postJson(route('forms.answer', $this->form), ['name' => 'Alice'])->assertSuccessful();
    $failure = $integration->events()->sole();
    $history = route('open.forms.integrations.events', [$this->form, $integration]);
    $this->getJson($history)->assertOk()
        ->assertJsonPath('0.status', 'Error')
        ->assertJsonPath('0.data.status', 200)
        ->assertJsonPath('0.data.message', 'Telegram rejected the message.')
        ->assertJsonPath('0.can_retry', true)
        ->assertDontSee('synthetic-');
    Mail::assertQueued(FormIntegrationsEventCreationConfirmationMail::class, 1);

    $retry = route('open.forms.integrations.events.retry', [$this->form, $integration, $failure]);
    $this->postJson($retry)->assertOk()
        ->assertJsonPath('type', 'success')
        ->assertJsonPath('event.status', 'Success')
        ->assertJsonPath('event.data.retry_of', $failure->id)
        ->assertJsonPath('event.data.status', 200);
    $this->getJson($history)->assertOk()
        ->assertJsonCount(2)
        ->assertJsonPath('0.status', 'Success')
        ->assertJsonPath('1.can_retry', false);
    $this->postJson($retry)->assertUnprocessable();
    Http::assertSentCount(2);
    foreach (Http::recorded() as [$request]) {
        expect($request['chat_id'])->toBe('-12345')
            ->and($request['text'])->toContain('Alice');
    }
});

it('blocks replay when Telegram did not confirm delivery', function ($body): void {
    Http::fake(['https://api.telegram.org/*' => Http::response($body, 200)]);
    $integration = createTelegramDeliveryIntegration($this->user, $this->form);
    $this->postJson(route('forms.answer', $this->form), ['name' => 'Alice'])->assertSuccessful();
    $event = $integration->events()->sole();

    $this->getJson(route('open.forms.integrations.events', [$this->form, $integration]))
        ->assertOk()
        ->assertJsonPath('0.status', 'Unknown')
        ->assertJsonPath('0.data.status', 200)
        ->assertJsonPath('0.data.message', 'Telegram did not confirm delivery. Check the chat before sending again.')
        ->assertJsonPath('0.can_retry', false)
        ->assertDontSee('synthetic-');
    $this->postJson(route('open.forms.integrations.events.retry', [$this->form, $integration, $event]))
        ->assertUnprocessable();
    Http::assertSentCount(1);
})->with([
    'invalid JSON' => ['<html>synthetic-proxy-response</html>'],
    'missing acknowledgement' => [['description' => 'synthetic-response-secret']],
    'non-boolean acknowledgement' => [['ok' => 'false']],
]);

it('isolates a malformed webhook configuration from the next delivery', function ($invalidConfig): void {
    Http::fake(['https://example.com/valid' => Http::response('', 204)]);
    $invalid = $this->form->integrations()->createQuietly([
        'integration_id' => 'webhook',
        'status' => 'active',
        'data' => $invalidConfig,
    ]);
    $valid = $this->form->integrations()->createQuietly([
        'integration_id' => 'webhook',
        'status' => 'active',
        'data' => ['webhook_url' => 'https://example.com/valid'],
    ]);

    (new NotifyFormSubmission())->handle(new FormSubmitted($this->form, ['submission_id' => 42]));

    expect($invalid->events()->sole()->status)->toBe('error')
        ->and(json_encode($invalid->events()->sole()->data))->not->toContain('synthetic-')
        ->and($valid->events()->sole()->status)->toBe('success');
    Http::assertSentCount(1);
})->with([
    'invalid URL' => [['webhook_url' => ['synthetic-invalid-url']]],
    'invalid signing secret' => [['webhook_url' => 'https://example.com/invalid', 'webhook_secret' => ['synthetic-secret']]],
]);

it('skips a retry when Telegram credentials are unavailable', function ($token, $chatId, $reason): void {
    Http::fake();
    config(['services.telegram.bot_token' => $token]);
    $integration = createTelegramDeliveryIntegration($this->user, $this->form, $chatId);
    $submission = $this->form->submissions()->create([
        'status' => FormSubmission::STATUS_COMPLETED, 'data' => ['name' => 'Alice'],
    ]);
    $failure = $integration->events()->createQuietly([
        'status' => 'error', 'data' => ['submission_id' => $submission->id],
    ]);
    $this->postJson(route('open.forms.integrations.events.retry', [$this->form, $integration, $failure]))
        ->assertOk()
        ->assertJsonPath('type', 'warning')
        ->assertJsonPath('message', $reason . ' No request was sent.')
        ->assertJsonPath('event.status', 'Skipped')
        ->assertJsonPath('event.data.retry_of', $failure->id);
    Http::assertNothingSent();
    Mail::assertNotQueued(FormIntegrationsEventCreationConfirmationMail::class);
})->with([
    'blank chat' => ['synthetic-bot-token', ' ', 'Telegram chat is missing.'],
    'zero chat' => ['synthetic-bot-token', '0', 'Telegram chat is missing.'],
    'disabled token' => [false, '12345', 'Telegram bot token is missing.'],
    'blank token' => [' ', '12345', 'Telegram bot token is missing.'],
]);

it('keeps one Telegram outcome when the notification queue fails', function ($retry): void {
    $integration = createTelegramDeliveryIntegration($this->user, $this->form);
    $submission = $this->form->submissions()->create([
        'status' => FormSubmission::STATUS_COMPLETED, 'data' => ['name' => 'Alice'],
    ]);
    Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => false], 400)]);
    Event::listen(FormIntegrationsEventCreated::class, function (): never {
        throw new RuntimeException('Notification queue unavailable');
    });

    if ($retry) {
        $failure = $integration->events()->createQuietly([
            'status' => 'error', 'data' => ['submission_id' => $submission->id],
        ]);
        $this->postJson(route('open.forms.integrations.events.retry', [$this->form, $integration, $failure]))
            ->assertOk()
            ->assertJsonPath('event.status', 'Error')
            ->assertJsonPath('event.data.retry_of', $failure->id);
    } else {
        (new NotifyFormSubmission())->handle(new FormSubmitted($this->form, ['submission_id' => $submission->id]));
    }

    Http::assertSentCount(1);
    expect($integration->events()->count())->toBe($retry ? 2 : 1)
        ->and($integration->events()->latest('id')->first()->status)->toBe('error');
})->with(['first attempt' => false, 'retry' => true]);

it('keeps old webhook diagnostics private when the integration changes before mail delivery', function ($change, $legacyData): void {
    $integration = $this->form->integrations()->createQuietly([
        'integration_id' => 'webhook',
        'status' => 'active',
    ]);
    $event = $integration->events()->createQuietly(['status' => 'error', 'data' => $legacyData]);
    $queuedMail = serialize(new FormIntegrationsEventCreationConfirmationMail($event));

    if ($change === 'deleted') {
        $integration->delete();
    } else {
        $integration->updateQuietly(['integration_id' => 'zapier']);
        $this->getJson(route('open.forms.integrations.events', [$this->form, $integration]))
            ->assertOk()->assertDontSee('synthetic-');
    }

    unserialize($queuedMail)->assertDontSeeInHtml('synthetic-');
})->with([
    'soft deleted' => ['deleted', ['message' => 'synthetic-url', 'response' => ['body' => 'synthetic-secret']]],
    'changed after rejection' => ['changed', ['status' => 422, 'response' => ['body' => 'synthetic-secret']]],
    'changed after timeout' => ['changed', ['message' => 'Timeout at https://example.com/synthetic-secret']],
]);

it('preserves useful non-webhook diagnostics', function ($type, $data): void {
    $integration = $this->form->integrations()->createQuietly(['integration_id' => $type, 'status' => 'active']);
    $integration->events()->createQuietly(['status' => 'error', 'data' => $data]);

    $this->getJson(route('open.forms.integrations.events', [$this->form, $integration]))
        ->assertOk()->assertJsonPath('0.data', $data);
})->with([
    'Zapier' => ['zapier', ['message' => 'The webhook URL is missing']],
    'Sheets' => ['google_sheets', ['operation' => 'spreadsheet_setup', 'message' => 'The Google spreadsheet is not initialized.']],
    'email' => ['email', ['email' => ['version' => 1, 'outcome' => 'rejected']]],
]);
