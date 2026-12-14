<?php

use App\Events\Forms\FormSubmitted;
use App\Events\Models\FormIntegrationCreated;
use App\Integrations\Google\Google;
use App\Integrations\Google\Sheets\SpreadsheetManager;
use App\Listeners\Forms\NotifyFormSubmission;
use App\Models\Forms\Form;
use App\Models\Forms\FormSubmission;
use App\Models\Integration\FormIntegration;
use App\Models\OAuthProvider;
use App\Service\Integrations\RetryIntegrationEvent;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;

it('reports a disconnected Google account before creating a client', function (): void {
    $integration = (new FormIntegration())->setRelation('provider', null);

    expect(fn (): Google => new Google($integration))
        ->toThrow(RuntimeException::class, 'Google account is no longer connected.');
});

it('preserves the original Sheets submission time when a failed delivery is retried', function (): void {
    Mail::fake();
    $user = $this->createUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user));
    $provider = OAuthProvider::factory()->for($user)->create();
    // An uninitialized sheet fails before Google receives a request.
    $integration = FormIntegration::factory()->for($form)->for($provider, 'provider')->createQuietly([
        'integration_id' => 'google_sheets',
    ]);
    $submission = $form->submissions()->create([
        'status' => FormSubmission::STATUS_COMPLETED,
        'data' => ['name' => 'Test'],
    ]);

    $timestamp = '2026-12-09T08:30:00Z';
    $submission->submitted_at = \Illuminate\Support\Carbon::parse($timestamp);
    $submission->save();
    $event = new FormSubmitted($form, ['submission_id' => $submission->id]);
    $event->submittedAt = (float) strtotime('2026-12-09T10:00:00Z');
    $delivery = NotifyFormSubmission::getIntegrationHandler($event, $integration)->run();
    expect($delivery->status)->toBe('error')
        ->and($delivery->data->submitted_at)->toBe($timestamp);

    $retry = app(RetryIntegrationEvent::class)->handle($integration, $delivery->id);
    expect($retry->status)->toBe('error')
        ->and($retry->data->submitted_at)->toBe($timestamp);
});

it('still syncs an older Sheets event if its optional timestamp lookup fails', function (): void {
    $user = $this->createUser();
    $storedForm = $this->createForm($user, $this->createUserWorkspace($user));
    $provider = OAuthProvider::factory()->for($user)->create();
    $integration = FormIntegration::factory()->for($storedForm)->for($provider, 'provider')->createQuietly([
        'integration_id' => 'google_sheets',
        'data' => ['spreadsheet_id' => 'fixture'],
    ]);

    $form = Mockery::mock(Form::class)->makePartial();
    $form->setRawAttributes($storedForm->getAttributes(), true);
    $submissions = Mockery::mock(HasMany::class);
    $form->shouldReceive('submissions')->once()->andReturn($submissions);
    $submissions->shouldReceive('find')->once()->with(42, ['submitted_at'])->andThrow(
        new QueryException('sqlite', 'select submitted_at', [], new RuntimeException('Transient read error'))
    );

    $google = Mockery::mock(Google::class);
    $sheets = Mockery::mock(SpreadsheetManager::class);
    $google->shouldReceive('sheets')->once()->andReturn($sheets);
    $sheets->shouldReceive('submit')->once()->with(['submission_id' => 42], null, null)->andReturnSelf();
    app()->bind(Google::class, fn (): Google => $google);

    $event = new FormSubmitted($form, ['submission_id' => 42]);
    $delivery = NotifyFormSubmission::getIntegrationHandler($event, $integration)->run();
    expect($delivery->status)->toBe('success')
        ->and($delivery->data->submitted_at)->toBeNull();
});

it('preserves the current Sheets destination and column reservation when saving stale settings', function (): void {
    $user = $this->actingAsProUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user));
    $provider = OAuthProvider::factory()->for($user)->create();
    $layout = [
        'spreadsheet_id' => 'current',
        'url' => 'https://docs.google.com/spreadsheets/d/current',
        'columns' => [
            ['id' => 'name', 'name' => 'Name'],
            ['id' => null, 'name' => 'Submitted at (UTC)', 'kind' => 'submitted_at', 'sheet_id' => 5],
        ],
    ];
    $integration = FormIntegration::factory()->for($form)->for($provider, 'provider')->createQuietly([
        'integration_id' => 'google_sheets',
        'status' => 'active',
        'data' => $layout,
    ]);

    $this->putJson(route('open.forms.integrations.update', [$form, $integration->id]), [
        'integration_id' => 'google_sheets',
        'status' => 'inactive',
        'oauth_id' => $provider->id,
        'data' => [...$layout, 'columns' => [$layout['columns'][0]]],
    ])->assertSuccessful()->assertJsonPath('form_integration.status', 'inactive');

    expect(json_decode($integration->fresh()->getRawOriginal('data'), true))->toBe($layout);
});

it('lets only the Google Sheets setup assign the spreadsheet destination on creation', function (): void {
    Event::fake([FormIntegrationCreated::class]);
    $user = $this->actingAsProUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user));
    $provider = OAuthProvider::factory()->for($user)->create();

    $response = $this->postJson(route('open.forms.integrations.create', $form), [
        'integration_id' => 'google_sheets',
        'status' => 'active',
        'oauth_id' => $provider->id,
        'data' => ['spreadsheet_id' => 'client-supplied', 'columns' => [['id' => 'name', 'name' => 'Name']]],
    ])->assertSuccessful();

    $integration = FormIntegration::findOrFail($response->json('form_integration.id'));
    expect((array) $integration->data)->toBe([]);
});
