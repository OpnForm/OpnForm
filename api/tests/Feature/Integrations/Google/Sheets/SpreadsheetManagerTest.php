<?php

use App\Integrations\Data\SpreadsheetData;
use App\Integrations\Google\Google;
use App\Integrations\Google\Sheets\SpreadsheetManager;
use App\Events\Forms\FormSubmitted;
use App\Jobs\Form\StoreFormSubmissionJob;
use App\Jobs\Form\WriteGoogleSheetsSubmissionTimestamp;
use App\Listeners\Forms\NotifyFormSubmission;
use App\Models\Integration\FormIntegration;
use App\Models\OAuthProvider;
use Google\Client as GoogleClient;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Bus;

use function PHPUnit\Framework\assertCount;
use function PHPUnit\Framework\assertEquals;
use function PHPUnit\Framework\assertSame;
use function PHPUnit\Framework\assertTrue;

test('build columns', function () {
    /** @var \App\Models\User $user */
    $user = $this->createUser();

    /** @var \App\Models\Workspace $workspace */
    $workspace = $this->createUserWorkspace($user);

    /** @var \App\Models\Forms $form */
    $form = $this->createForm($user, $workspace);

    /** @var \App\Models\OAuthProvider $provider */
    $provider = OAuthProvider::factory()
        ->for($user)
        ->create();

    /** @var FormIntegration $integration */
    $integration = FormIntegration::factory()
        ->for($form)
        ->for($provider, 'provider')
        ->create([
            'data' => new SpreadsheetData(
                url: 'https://google.com',
                spreadsheet_id: 'sp_test',
                columns: []
            )
        ]);

    $google = new Google($integration);

    $manager = new SpreadsheetManager($google, $integration);

    $columns = $manager->buildColumns();

    assertCount(14, $columns);

    foreach ($columns as $key => $column) {
        assertEquals($form->properties[$key]['id'], $column['id']);
        assertEquals($form->properties[$key]['name'], $column['name']);
    }
});

test('update columns', function () {
    /** @var \App\Models\User $user */
    $user = $this->createUser();

    /** @var \App\Models\Workspace $workspace */
    $workspace = $this->createUserWorkspace($user);

    /** @var \App\Models\Forms $form */
    $form = $this->createForm($user, $workspace);

    $form->update([
        'properties' => [
            ['id' => '000', 'name' => 'First', 'type' => 'text'],
            ['id' => '001', 'name' => 'Second', 'type' => 'text'],
        ]
    ]);

    /** @var \App\Models\OAuthProvider $provider */
    $provider = OAuthProvider::factory()
        ->for($user)
        ->create();

    /** @var FormIntegration $integration */
    $integration = FormIntegration::factory()
        ->for($form)
        ->for($provider, 'provider')
        ->create([
            'data' => new SpreadsheetData(
                url: 'https://google.com',
                spreadsheet_id: 'sp_test',
                columns: [
                    ['id' => '000', 'name' => 'First', 'type' => 'text'],
                    ['id' => '001', 'name' => 'Second', 'type' => 'text'],
                ]
            )
        ]);


    $google = new Google($integration);
    $manager = new SpreadsheetManager($google, $integration);

    $manager->buildColumns();

    $form->update([
        'properties' => [
            ['id' => '000', 'name' => 'First name', 'type' => 'text'],
            ['id' => '002', 'name' => 'Email', 'type' => 'text'],
        ]
    ]);

    $integration->refresh();
    $columns = $manager->buildColumns();

    assertCount(3, $columns);
    assertEquals('First name', $columns[0]['name']);
    assertEquals('Second', $columns[1]['name']);
    assertEquals('Email', $columns[2]['name']);
});

test('build row', function () {
    /** @var \App\Models\User $user */
    $user = $this->createUser();

    /** @var \App\Models\Workspace $workspace */
    $workspace = $this->createUserWorkspace($user);

    /** @var \App\Models\Forms $form */
    $form = $this->createForm($user, $workspace);

    $form->update([
        'properties' => [
            ['id' => '000', 'name' => 'First', 'type' => 'text'],
            ['id' => '001', 'name' => 'Second', 'type' => 'text'],
            ['id' => '002', 'name' => 'Third', 'type' => 'text'],
        ]
    ]);

    /** @var \App\Models\OAuthProvider $provider */
    $provider = OAuthProvider::factory()
        ->for($user)
        ->create();

    /** @var FormIntegration $integration */
    $integration = FormIntegration::factory()
        ->for($form)
        ->for($provider, 'provider')
        ->create([
            'data' => new SpreadsheetData(
                url: 'https://google.com',
                spreadsheet_id: 'sp_test',
                columns: [
                    ['id' => '000', 'name' => 'First'],
                    ['id' => '001', 'name' => 'Second'],
                    ['id' => '002', 'name' => 'Third'],
                ]
            )
        ]);


    $google = new Google($integration);
    $manager = new SpreadsheetManager($google, $integration);

    $submission = [
        '002' => 'Third value',
        '000' => 'First value',
    ];

    $row = $manager->buildRow($submission);

    assertSame(['First value', '', 'Third value'], $row);
});

test('build row uses the workspace policy for file links', function () {
    /** @var \App\Models\User $user */
    $user = $this->createUser();

    /** @var \App\Models\Workspace $workspace */
    $workspace = $this->createUserWorkspace($user);
    $workspace->update([
        'settings' => [
            'external_file_links' => [
                'expires_in_hours' => 72,
            ],
        ],
    ]);

    /** @var \App\Models\Forms\Form $form */
    $form = $this->createForm($user, $workspace, [
        'properties' => [
            ['id' => 'upload', 'name' => 'Upload', 'type' => 'files'],
        ],
    ]);
    $form->load('workspace');

    /** @var \App\Models\OAuthProvider $provider */
    $provider = OAuthProvider::factory()
        ->for($user)
        ->create();

    /** @var FormIntegration $integration */
    $integration = FormIntegration::factory()
        ->for($form)
        ->for($provider, 'provider')
        ->create([
            'data' => new SpreadsheetData(
                url: 'https://google.com',
                spreadsheet_id: 'sp_test',
                columns: [
                    ['id' => 'upload', 'name' => 'Upload'],
                ]
            )
        ]);

    $now = \Carbon\Carbon::parse('2026-07-17 17:00:00');
    \Carbon\Carbon::setTestNow($now);

    try {
        $manager = new SpreadsheetManager(new Google($integration), $integration);
        $row = $manager->buildRow(['upload' => ['weekend-upload.png']]);
    } finally {
        \Carbon\Carbon::setTestNow();
    }

    parse_str((string) parse_url($row[0], PHP_URL_QUERY), $queryParameters);

    assertSame($now->copy()->addHours(72)->timestamp, (int) $queryParameters['expires']);
    assertTrue(isset($queryParameters['signature']));
});

function mockSheetsClient(array $responses, array &$requests): Google
{
    $handler = HandlerStack::create(new MockHandler($responses));
    $handler->push(Middleware::history($requests));
    $client = new GoogleClient();
    $client->setHttpClient(new Client(['handler' => $handler]));
    $google = Mockery::mock(Google::class);
    $google->shouldReceive('getClient')->andReturn($client);

    return $google;
}

function sheetResponse(array $data = [], int $status = 200): Response
{
    return new Response($status, [], json_encode((object) $data));
}

function liveSheetRow(string $answer, string $note = ''): Response
{
    return sheetResponse(['sheets' => [[
        'properties' => ['sheetId' => 5],
        'data' => [[
            'startRow' => 30, 'startColumn' => 0,
            'rowData' => [['values' => [['userEnteredValue' => ['stringValue' => $answer], 'note' => $note]]]],
        ]],
    ]]]);
}

function sheetPayload(array $requests, int $index): array
{
    return json_decode((string) $requests[$index]['request']->getBody(), true);
}

function submittedSheetFixture($test, $user): array
{
    $form = $test->createForm($user, $test->createUserWorkspace($user), [
        'properties' => [['id' => 'name', 'name' => 'Name', 'type' => 'text']],
    ]);
    $provider = OAuthProvider::factory()->for($user)->create();
    $integration = FormIntegration::factory()->for($form)->for($provider, 'provider')->createQuietly([
        'integration_id' => 'google_sheets',
        'data' => new SpreadsheetData('https://google.com', 'sp_test', [['id' => 'name', 'name' => 'Name']]),
    ]);

    return [$form, $integration];
}

test('puts the date on the verified response row without changing values, existing notes or column addresses', function () {
    [, $integration] = submittedSheetFixture($this, $this->createUser());
    $requests = [];
    $range = "'Today''s responses'!A31";
    $responses = [
        sheetResponse(),
        sheetResponse(['updates' => ['updatedRange' => $range]]),
        liveSheetRow('=example', 'Existing note'),
        sheetResponse(),
    ];
    $manager = new SpreadsheetManager(mockSheetsClient($responses, $requests), $integration);

    $target = $manager->submit(['name' => '=example']);
    assertCount(2, $requests);
    assertSame($range, $target['range']);
    assertSame([['Name']], sheetPayload($requests, 0)['data'][0]['values']);
    assertSame('A1:A1', sheetPayload($requests, 0)['data'][0]['range']);
    expect(urldecode($requests[1]['request']->getUri()->getPath()))->toEndWith('/values/A1:A1:append');
    expect($requests[1]['request']->getUri()->getQuery())->toContain('valueInputOption=RAW');
    assertSame([['=example']], sheetPayload($requests, 1)['values']);
    assertTrue(!isset($requests[1]['options']['timeout']));

    assertTrue($manager->writeTimestampNote('sp_test', $target['range'], $target['answers'], '2026-12-09T08:30:00Z'));
    assertCount(4, $requests);
    assertSame(3, $requests[2]['options']['timeout']);
    assertSame(3, $requests[3]['options']['timeout']);
    $write = sheetPayload($requests, 3)['requests'][0]['updateCells'];
    assertEquals(['sheetId' => 5, 'rowIndex' => 30, 'columnIndex' => 0], $write['start']);
    assertSame('note', $write['fields']);
    assertSame([['values' => [['note' => "Submitted at (UTC): 2026-12-09T08:30:00Z\nExisting note"]]]], $write['rows']);
    assertSame(['Name'], array_column($integration->fresh()->data->columns, 'name'));
});

test('records answer delivery before its note job and never replays the append', function (string $failure) {
    [$form, $integration] = submittedSheetFixture($this, $this->createUser());
    Bus::fake([WriteGoogleSheetsSubmissionTimestamp::class]);
    $requests = [];
    $responses = [
        sheetResponse(),
        sheetResponse(['updates' => ['updatedRange' => 'Responses!A31']]),
    ];
    if ($failure !== 'job delayed') {
        $responses[] = liveSheetRow($failure === 'answer moved' ? 'Other response' : 'New');
    }
    if ($failure === 'note rejected') {
        $responses[] = sheetResponse(['error' => ['message' => 'Protected cell']], 403);
    }
    $google = mockSheetsClient($responses, $requests);
    $google->shouldReceive('sheets')->andReturnUsing(fn () => new SpreadsheetManager($google, $integration));
    app()->bind(Google::class, fn () => $google);

    $event = new FormSubmitted($form, ['name' => 'New']);
    $event->completedAt = '2026-12-09T08:30:00Z';
    $delivery = NotifyFormSubmission::getIntegrationHandler($event, $integration)->run();

    assertSame('success', $delivery->status);
    assertCount(2, $requests);
    Bus::assertDispatchedTimes(WriteGoogleSheetsSubmissionTimestamp::class);
    if ($failure === 'job delayed') {
        $this->travel(31)->seconds();
    }
    Bus::dispatched(WriteGoogleSheetsSubmissionTimestamp::class)->first()->handle();

    $delivery->refresh();
    assertSame('success', $delivery->status);
    assertSame(WriteGoogleSheetsSubmissionTimestamp::WARNING, $delivery->data->warning);
    assertCount(count($responses), $requests);
    assertCount(1, array_filter($requests, fn ($item) => str_ends_with($item['request']->getUri()->getPath(), ':append')));
})->with(['job delayed', 'answer moved', 'note rejected']);

test('uses the original completion time when a partial response is later edited', function (bool $legacy) {
    [$form, $integration] = submittedSheetFixture($this, $this->actingAsProUser());
    $requests = [];
    $headers = sheetResponse();
    $appended = sheetResponse(['updates' => ['updatedRange' => 'Responses!A31']]);
    $responses = $legacy ? [sheetResponse(), $appended] : [
        $headers, $appended, liveSheetRow('Completed'), sheetResponse(),
        $headers, $appended, liveSheetRow('Edited'), sheetResponse(),
    ];
    $google = mockSheetsClient($responses, $requests);
    $google->shouldReceive('sheets')->times($legacy ? 1 : 4)->andReturnUsing(fn () => new SpreadsheetManager($google, $integration));
    app()->bind(Google::class, fn () => $google);

    $this->travelTo(now()->parse('2026-12-09T08:30:00Z'));
    $partial = new StoreFormSubmissionJob($form, ['is_partial' => true, 'name' => 'Draft']);
    $partial->handle();
    assertCount(0, $requests);

    $this->travel(15)->minutes();
    if ($legacy) {
        $form->submissions()->whereKey($partial->submissionId)->update(['status' => 'completed']);
    } else {
        $completion = new StoreFormSubmissionJob($form, ['submission_id' => $partial->submissionId, 'name' => 'Completed']);
        $this->travel(2)->hours();
        $completion->handle();
        assertSame('Submitted at (UTC): 2026-12-09T08:45:00Z', sheetPayload($requests, 3)['requests'][0]['updateCells']['rows'][0]['values'][0]['note']);
    }

    $this->travel(3)->hours();
    $this->putJson(route('open.forms.submissions.update', [$form, $partial->submissionId]), ['name' => 'Edited'])->assertSuccessful();

    assertCount(count($responses), $requests);
    $event = $integration->events()->latest('id')->firstOrFail();
    assertSame('success', $event->status);
    assertSame($legacy ? null : '2026-12-09T08:45:00Z', $event->data->submitted_at);
    if (!$legacy) {
        assertSame('Submitted at (UTC): 2026-12-09T08:45:00Z', sheetPayload($requests, 7)['requests'][0]['updateCells']['rows'][0]['values'][0]['note']);
    }
})->with(['completed after upgrade' => false, 'completed before upgrade' => true]);
