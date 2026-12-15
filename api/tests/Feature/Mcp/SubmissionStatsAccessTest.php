<?php

use App\Models\User;
use App\Service\Billing\Feature;
use App\Service\Forms\FormSummaryRateLimiter;
use App\Service\Telemetry\SendTelemetryJob;
use App\Service\Telemetry\TelemetryEvent;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;

beforeEach(function (): void {
    config(['app.debug' => false]);
    $user = User::factory()->create();
    $this->workspace = createUserWorkspace($user);
    $this->form = createForm($user, $this->workspace);
    Passport::actingAs($user, ['mcp:use'], 'oauth');
    Queue::fake();
    Exceptions::fake();
});

function callSubmissionStats(int $formId): TestResponse
{
    return test()->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 7,
        'method' => 'tools/call',
        'params' => [
            'name' => 'get_submission_stats',
            'arguments' => ['form_id' => $formId],
        ],
    ], [
        'Accept' => 'application/json, text/event-stream',
        'Authorization' => 'Bearer test-token',
    ]);
}

it('returns and counts plan denials separately over MCP', function (array $features, string $deniedFeature): void {
    if ($features !== []) {
        $this->workspace->update(['plan_overrides' => ['features' => $features]]);
    }

    Log::spy();

    callSubmissionStats($this->form->id)
        ->assertOk()
        ->assertHeaderMissing('WWW-Authenticate')
        ->assertJsonPath('id', 7)
        ->assertJsonPath('result.isError', true)
        ->assertJsonPath('result.content.0.text', 'A Pro plan is required to use this feature.')
        ->assertJsonPath('result._meta.opnform/error', [
            'code' => 'plan_required',
            'feature' => $deniedFeature,
            'required_tier' => 'pro',
        ])
        ->assertJsonMissingPath('result.structuredContent');

    Exceptions::assertNothingReported();
    Queue::assertPushed(SendTelemetryJob::class, 1);
    Queue::assertPushed(SendTelemetryJob::class, fn (SendTelemetryJob $job): bool => $job->eventName === TelemetryEvent::MCP_REQUEST->value()
        && $job->properties['tool'] === 'get_submission_stats'
        && $job->properties['outcome'] === 'plan_required');
    Log::shouldHaveReceived('info')->once()->withArgs(fn (string $message, array $context): bool => $message === 'MCP request completed'
        && $context['outcome'] === 'plan_required');
})->with([
    'free workspace' => [[], Feature::FORM_ANALYTICS],
    'only analytics granted' => [[Feature::FORM_ANALYTICS], Feature::FORM_SUMMARY],
]);

it('returns statistics and counts a success when both features are granted', function (): void {
    $this->workspace->update([
        'plan_overrides' => ['features' => [Feature::FORM_ANALYTICS, Feature::FORM_SUMMARY]],
    ]);

    callSubmissionStats($this->form->id)
        ->assertOk()
        ->assertJsonPath('result.isError', false)
        ->assertJsonPath('result.structuredContent.form_id', $this->form->id)
        ->assertJsonMissingPath('result._meta.opnform/error');

    Queue::assertPushed(SendTelemetryJob::class, fn (SendTelemetryJob $job): bool => $job->eventName === TelemetryEvent::MCP_REQUEST->value()
        && $job->properties['outcome'] === 'success');
});

it('checks form access before disclosing plan requirements', function (): void {
    $other = User::factory()->create();
    $form = createForm($other, createUserWorkspace($other));

    callSubmissionStats($form->id)
        ->assertOk()
        ->assertJsonPath('result.isError', true)
        ->assertSee('Form not found or not accessible.')
        ->assertJsonMissingPath('result._meta.opnform/error');
});

it('still reports unexpected statistics failures without exposing their details', function (): void {
    $this->workspace->update([
        'plan_overrides' => ['features' => [Feature::FORM_ANALYTICS, Feature::FORM_SUMMARY]],
    ]);
    $failure = new RuntimeException('Unexpected statistics failure');
    $this->mock(FormSummaryRateLimiter::class)->shouldReceive('attempt')->once()->andThrow($failure);

    callSubmissionStats($this->form->id)
        ->assertOk()
        ->assertJsonPath('result.isError', true)
        ->assertJsonPath('result.content.0.text', 'An internal server error occurred.')
        ->assertJsonMissingPath('result._meta.opnform/error');

    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception === $failure);
    Queue::assertPushed(SendTelemetryJob::class, fn (SendTelemetryJob $job): bool => $job->eventName === TelemetryEvent::MCP_REQUEST->value()
        && $job->properties['outcome'] === 'error');
});
