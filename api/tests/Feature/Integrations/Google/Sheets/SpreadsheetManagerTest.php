<?php

use App\Integrations\Data\SpreadsheetData;
use App\Integrations\Google\Google;
use App\Integrations\Google\Sheets\SpreadsheetManager;
use App\Jobs\Form\StoreFormSubmissionJob;
use App\Models\Integration\FormIntegration;
use App\Models\OAuthProvider;
use Google\Client as GoogleClient;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;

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

test('puts the date on the verified response row without changing values, existing notes or column addresses', function (bool $headersWereCleared) {
    [, $integration] = submittedSheetFixture($this, $this->createUser());
    $requests = [];
    $range = "'Today''s responses'!A1";
    $responses = [sheetResponse(['range' => $range, ...($headersWereCleared ? [] : ['values' => [['Name']]])])];
    if ($headersWereCleared) {
        $responses[] = sheetResponse();
    }
    $responses[] = sheetResponse(['updates' => ['updatedRange' => "'Today''s responses'!A31"]]);
    $responses[] = liveSheetRow('=example', 'Existing note');
    $responses[] = sheetResponse();
    $manager = (new SpreadsheetManager(mockSheetsClient($responses, $requests), $integration))
        ->submit(['name' => '=example'], '2026-12-09T08:30:00Z');

    assertCount(count($responses), $requests);
    $appendIndex = $headersWereCleared ? 2 : 1;
    assertSame(10, $requests[0]['options']['timeout']);
    assertSame(10, $requests[$appendIndex + 1]['options']['timeout']);
    assertSame(10, $requests[$appendIndex + 2]['options']['timeout']);
    assertTrue(!isset($requests[$appendIndex]['options']['timeout']));
    if ($headersWereCleared) {
        assertSame([['Name']], sheetPayload($requests, 1)['data'][0]['values']);
    }
    expect(urldecode($requests[$appendIndex]['request']->getUri()->getPath()))->toEndWith("/values/$range:append");
    expect($requests[$appendIndex]['request']->getUri()->getQuery())->toContain('valueInputOption=RAW');
    assertSame([['=example']], sheetPayload($requests, $appendIndex)['values']);
    $write = sheetPayload($requests, $appendIndex + 2)['requests'][0]['updateCells'];
    assertEquals(['sheetId' => 5, 'rowIndex' => 30, 'columnIndex' => 0], $write['start']);
    assertSame('note', $write['fields']);
    assertSame([['values' => [['note' => "Submitted at (UTC): 2026-12-09T08:30:00Z\nExisting note"]]]], $write['rows']);
    assertSame(['Name'], array_column($integration->fresh()->data->columns, 'name'));
    assertSame(false, $manager->timestampWasSkipped());
})->with([
    'headers intact' => false,
    'headers deleted in Google' => true,
]);

test('never resends an accepted response when its timestamp cannot be safely written', function (string $failure) {
    [, $integration] = submittedSheetFixture($this, $this->createUser());
    $requests = [];
    $responses = $failure === 'header read declined'
        ? [sheetResponse(['error' => ['message' => 'Quota exceeded']], 429), sheetResponse()]
        : [sheetResponse(['range' => 'Responses!A1', 'values' => [['Name']]])];
    $responses[] = sheetResponse(['updates' => ['updatedRange' => 'Responses!A31']]);
    if ($failure !== 'header read declined') {
        $responses[] = liveSheetRow($failure === 'answer moved' ? 'Other response' : 'New');
    }
    if ($failure === 'note rejected') {
        $responses[] = sheetResponse(['error' => ['message' => 'Protected cell']], 403);
    }

    $manager = (new SpreadsheetManager(mockSheetsClient($responses, $requests), $integration))
        ->submit(['name' => 'New'], '2026-12-09T08:30:00Z');

    assertTrue($manager->timestampWasSkipped());
    assertCount(count($responses), $requests);
    assertCount(1, array_filter($requests, fn ($item) => str_ends_with($item['request']->getUri()->getPath(), ':append')));
})->with(['header read declined', 'answer moved', 'note rejected']);

test('uses the original completion time when a partial response is later edited', function (bool $legacy) {
    [$form, $integration] = submittedSheetFixture($this, $this->actingAsProUser());
    $requests = [];
    $headers = sheetResponse(['range' => 'Responses!A1', 'values' => [['Name']]]);
    $appended = sheetResponse(['updates' => ['updatedRange' => 'Responses!A31']]);
    $responses = $legacy ? [sheetResponse(), $appended] : [
        $headers, $appended, liveSheetRow('Completed'), sheetResponse(),
        $headers, $appended, liveSheetRow('Edited'), sheetResponse(),
    ];
    $google = mockSheetsClient($responses, $requests);
    $google->shouldReceive('sheets')->times($legacy ? 1 : 2)->andReturnUsing(fn () => new SpreadsheetManager($google, $integration));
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
