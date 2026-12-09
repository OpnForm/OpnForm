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

function existingSheetMetadata(
    array $protectedRanges = [],
    int $width = 4,
    array $precedingSheets = [],
): Response {
    return sheetResponse(['sheets' => [
        ...$precedingSheets,
        [
            'properties' => ['sheetId' => 5, 'title' => "Today's responses", 'index' => count($precedingSheets), 'gridProperties' => ['columnCount' => $width]],
            'protectedRanges' => $protectedRanges,
        ],
    ]]);
}

function existingSheetTail(array $rows = []): Response
{
    return sheetResponse(['sheets' => [[
        'properties' => ['sheetId' => 5],
        'data' => [['startColumn' => 1, 'rowData' => $rows]],
    ]]]);
}

function timestampWorksheet(
    FormIntegration $integration,
    int $sheetId = 5,
    string $title = "Today's responses",
    ?int $markerColumn = 1,
    array $precedingSheets = [],
): Response {
    $metadata = $markerColumn === null ? [] : [['developerMetadata' => [[
        'metadataKey' => 'opnform_submission_timestamp',
        'metadataValue' => $integration->id . ':1',
        'location' => ['dimensionRange' => [
            'sheetId' => $sheetId, 'dimension' => 'COLUMNS', 'startIndex' => $markerColumn, 'endIndex' => $markerColumn + 1,
        ]],
    ]]]];

    return sheetResponse(['sheets' => [
        ...$precedingSheets,
        ['properties' => ['sheetId' => $sheetId, 'title' => $title], 'data' => [['columnMetadata' => $metadata]]],
    ]]);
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

test('creates a date column immediately after the submission ID for a new sheet', function () {
    [$form, $integration] = submittedSheetFixture($this, $this->createUser());
    $integration->updateQuietly(['data' => []]);
    $requests = [];
    $manager = new SpreadsheetManager(mockSheetsClient([
        sheetResponse(['spreadsheetId' => 'new_sheet', 'spreadsheetUrl' => 'https://google.com/new']),
        sheetResponse(), sheetResponse(),
        timestampWorksheet($integration, sheetId: 0, title: 'Sheet1'),
        sheetResponse(), sheetResponse(),
    ], $requests), $integration);

    $manager->create($form);
    $manager->submit(['submission_id' => 12, 'name' => '=example'], '2026-12-09T08:30:00Z');

    assertSame(0, sheetPayload($requests, 0)['sheets'][0]['properties']['sheetId']);
    assertSame([null, null, 'name'], array_map(fn ($column) => $column->id, $integration->fresh()->data->columns));
    assertSame(1, sheetPayload($requests, 1)['requests'][1]['repeatCell']['range']['startColumnIndex']);
    assertSame('DATE_TIME', sheetPayload($requests, 1)['requests'][1]['repeatCell']['cell']['userEnteredFormat']['numberFormat']['type']);
    assertSame([['Submission ID', 'Submitted at (UTC)', 'Name']], sheetPayload($requests, 2)['data'][0]['values']);
    assertSame('RAW', sheetPayload($requests, 4)['valueInputOption']);
    assertSame([['12', 46365.35416666667, '=example']], sheetPayload($requests, 5)['values']);
    expect($requests[5]['request']->getUri()->getQuery())->toContain('valueInputOption=RAW');
});

test('appends a native date at the end of an existing integration without shifting its answers', function () {
    [$form, $integration] = submittedSheetFixture($this, $this->createUser());
    $requests = [];
    $responses = [
        existingSheetMetadata(), existingSheetTail(), sheetResponse(), sheetResponse(), sheetResponse(),
        timestampWorksheet($integration), sheetResponse(), sheetResponse(),
    ];
    $google = mockSheetsClient($responses, $requests);
    $manager = new SpreadsheetManager($google, $integration);
    $nextIntegration = $integration->fresh();
    $nextManager = new SpreadsheetManager($google, $nextIntegration);

    $manager->submit(['name' => 'First'], '2026-12-09T08:30:00Z', hrtime(true) / 1e9 + 2);
    $form->update(['properties' => [
        ['id' => 'name', 'name' => 'Full name', 'type' => 'text'],
        ['id' => 'email', 'name' => 'Email', 'type' => 'email'],
    ]]);
    $nextIntegration->setRelation('form', $form);
    $nextManager->submit(['name' => 'Second', 'email' => 'person@example.test'], '2026-12-09T12:00:00Z', hrtime(true) / 1e9 + 2);

    assertCount(8, $requests);
    assertSame('GET', $requests[0]['request']->getMethod());
    expect(urldecode($requests[1]['request']->getUri()->getQuery()))->toContain("'Today''s responses'!B:D");
    expect(urldecode($requests[4]['request']->getUri()->getPath()))->toContain("'Today''s responses'!A1:B1");
    expect(urldecode($requests[7]['request']->getUri()->getPath()))->toContain("'Today''s responses'!A1:C1");
    expect($requests[0]['options']['timeout'])->toBeGreaterThan(0)->toBeLessThanOrEqual(2);
    $setup = sheetPayload($requests, 2)['requests'];
    assertEquals(['sheetId' => 5, 'rowIndex' => 0, 'columnIndex' => 1], $setup[0]['updateCells']['start']);
    assertSame('DATE_TIME', $setup[1]['repeatCell']['cell']['userEnteredFormat']['numberFormat']['type']);
    assertSame([['Name', 'Submitted at (UTC)']], sheetPayload($requests, 3)['data'][0]['values']);
    assertSame([['First', 46365.35416666667]], sheetPayload($requests, 4)['values']);
    assertSame([['Full name', 'Submitted at (UTC)', 'Email']], sheetPayload($requests, 6)['data'][0]['values']);
    assertSame([['Second', 46365.5, 'person@example.test']], sheetPayload($requests, 7)['values']);
});

test('extends a legacy worksheet by one column if existing answers fill its grid', function () {
    [, $integration] = submittedSheetFixture($this, $this->createUser());
    $requests = [];
    $manager = new SpreadsheetManager(mockSheetsClient([
        existingSheetMetadata(width: 1), sheetResponse(), sheetResponse(), sheetResponse(),
    ], $requests), $integration);

    $manager->submit(['name' => 'New'], '2026-12-09T08:30:00Z', hrtime(true) / 1e9 + 2);

    assertCount(4, $requests);
    assertEquals(['sheetId' => 5, 'dimension' => 'COLUMNS', 'length' => 1], sheetPayload($requests, 1)['requests'][0]['appendDimension']);
    assertSame([['Name', 'Submitted at (UTC)']], sheetPayload($requests, 2)['data'][0]['values']);
    assertSame([['New', 46365.35416666667]], sheetPayload($requests, 3)['values']);
});

test('preserves the original write path if adding a legacy date column is unsafe', function (string $reason) {
    [, $integration] = submittedSheetFixture($this, $this->createUser());
    $requests = [];
    $responses = match ($reason) {
        'custom column to the right' => [existingSheetMetadata(), existingSheetTail([['values' => [[], ['userEnteredValue' => ['stringValue' => 'Custom']]]]])],
        'formula result from the response columns' => [existingSheetMetadata(), existingSheetTail([[], ['values' => [['effectiveValue' => ['numberValue' => 10]]]]])],
        'hidden tab ahead of the visible tab' => [existingSheetMetadata(precedingSheets: [['properties' => [
            'sheetId' => 8, 'title' => 'Archive', 'index' => 0, 'hidden' => true, 'gridProperties' => ['columnCount' => 4],
        ]]]), existingSheetTail([['values' => [['userEnteredValue' => ['stringValue' => 'Manual column']]]]])],
        'formula below a blank header' => [existingSheetMetadata(), existingSheetTail([[], ['values' => [['userEnteredValue' => ['formulaValue' => '=ROW()']]]]])],
        'protected cells below the header' => [existingSheetMetadata(protectedRanges: [['range' => [
            'sheetId' => 5, 'startColumnIndex' => 1, 'endColumnIndex' => 2, 'startRowIndex' => 5,
        ]]]), existingSheetTail()],
        'Google read quota exceeded' => [sheetResponse(['error' => ['message' => 'Quota exceeded']], 429)],
        'Google refuses setup' => [existingSheetMetadata(), existingSheetTail(), sheetResponse(['error' => ['message' => 'Protected range']], 403)],
        'time budget exhausted' => [],
    };
    $responses[] = sheetResponse();
    $responses[] = sheetResponse();
    $manager = new SpreadsheetManager(mockSheetsClient($responses, $requests), $integration);

    $deadline = hrtime(true) / 1e9 + ($reason === 'time budget exhausted' ? -1 : 2);
    $manager->submit(['name' => 'New'], '2026-12-09T08:30:00Z', $deadline);

    assertCount(count($responses), $requests);
    $headerIndex = count($responses) - 2;
    assertSame([['Name']], sheetPayload($requests, $headerIndex)['data'][0]['values']);
    assertSame('A1:A1', sheetPayload($requests, $headerIndex)['data'][0]['range']);
    assertSame([['New']], sheetPayload($requests, $headerIndex + 1)['values']);
    assertSame(['Name'], array_column($integration->fresh()->data->columns, 'name'));
    if ($reason === 'hidden tab ahead of the visible tab') {
        expect(urldecode($requests[1]['request']->getUri()->getQuery()))->toContain("'Today''s responses'!B:D");
    }
})->with(['custom column to the right', 'formula result from the response columns', 'hidden tab ahead of the visible tab', 'formula below a blank header', 'protected cells below the header', 'Google read quota exceeded', 'Google refuses setup', 'time budget exhausted']);

test('does not re-create a workbook if the first date format attempt fails', function () {
    [$form, $integration] = submittedSheetFixture($this, $this->createUser());
    $integration->updateQuietly(['data' => []]);
    $requests = [];
    $created = sheetResponse([
        'spreadsheetId' => 'new_sheet', 'spreadsheetUrl' => 'https://google.com/new',
        'sheets' => [['properties' => ['sheetId' => 0, 'title' => 'Sheet1']]],
    ]);
    $google = mockSheetsClient([
        $created, sheetResponse(['error' => ['message' => 'Quota exceeded']], 429), $created,
        timestampWorksheet($integration, sheetId: 0, title: 'Sheet1', markerColumn: null), sheetResponse(), sheetResponse(),
    ], $requests);

    expect(fn () => (new SpreadsheetManager($google, $integration))->create($form))->toThrow(\Google\Service\Exception::class);
    assertSame('new_sheet', $integration->fresh()->data->spreadsheet_id);
    (new SpreadsheetManager($google, $integration->fresh()))->create($form);

    assertCount(6, $requests);
    assertSame('GET', $requests[2]['request']->getMethod());
    assertSame([['Submission ID', 'Submitted at (UTC)', 'Name']], sheetPayload($requests, 5)['data'][0]['values']);
});

test('does not configure a timestamp if a field claimed the slot after the remote check', function () {
    [$form, $integration] = submittedSheetFixture($this, $this->createUser());
    $requests = [];
    $google = mockSheetsClient([
        existingSheetMetadata(),
        function () use ($form, $integration) {
            $form->update(['properties' => [
                ['id' => 'name', 'name' => 'Name', 'type' => 'text'],
                ['id' => 'email', 'name' => 'Email', 'type' => 'email'],
            ]]);
            $other = $integration->fresh();
            $other->updateQuietly(['data' => new SpreadsheetData(
                'https://google.com',
                'sp_test',
                [['id' => 'name', 'name' => 'Name'], ['id' => 'email', 'name' => 'Email']]
            )]);

            return existingSheetTail();
        },
        sheetResponse(), sheetResponse(),
    ], $requests);
    $manager = new SpreadsheetManager($google, $integration);

    $manager->submit(['name' => 'New', 'email' => 'example@test.local'], '2026-12-09T08:30:00Z', hrtime(true) / 1e9 + 2);

    assertCount(4, $requests);
    assertSame([['Name', 'Email']], sheetPayload($requests, 2)['data'][0]['values']);
    assertSame([['New', 'example@test.local']], sheetPayload($requests, 3)['values']);
});

test('keeps new fields clear of an unconfirmed timestamp slot and recovers it from the sheet marker', function () {
    [$form, $integration] = submittedSheetFixture($this, $this->createUser());
    $requests = [];
    $google = mockSheetsClient([
        existingSheetMetadata(), existingSheetTail(),
        sheetResponse(['error' => ['message' => 'Outcome unclear']], 503), sheetResponse(), sheetResponse(),
        timestampWorksheet($integration, markerColumn: null), sheetResponse(), sheetResponse(),
        existingSheetMetadata(precedingSheets: [['properties' => ['sheetId' => 8, 'title' => 'New first tab', 'index' => 0]]]),
        timestampWorksheet($integration), sheetResponse(), sheetResponse(),
    ], $requests);
    $timestamp = '2026-12-09T08:30:00Z';

    (new SpreadsheetManager($google, $integration))->submit(['name' => 'First'], $timestamp, hrtime(true) / 1e9 + 2);
    assertSame([['First']], sheetPayload($requests, 4)['values']);
    assertSame('timestamp_pending', $integration->fresh()->data->columns[1]->kind);

    $form->update(['properties' => [
        ['id' => 'name', 'name' => 'Name', 'type' => 'text'],
        ['id' => 'email', 'name' => 'Email', 'type' => 'email'],
    ]]);
    (new SpreadsheetManager($google, $integration->fresh()))->submit(['name' => 'Second', 'email' => 'example@test.local'], $timestamp, hrtime(true) / 1e9 + 2);
    assertSame([['Second', null, 'example@test.local']], sheetPayload($requests, 7)['values']);

    $this->travel(61)->seconds();
    (new SpreadsheetManager($google, $integration->fresh()))->submit(['name' => 'Third', 'email' => 'example@test.local'], $timestamp, hrtime(true) / 1e9 + 2);
    assertCount(12, $requests);
    assertSame([['Third', 46365.35416666667, 'example@test.local']], sheetPayload($requests, 11)['values']);
});

test('finds the original worksheet by ID when its old title is reused', function () {
    [, $integration] = submittedSheetFixture($this, $this->createUser());
    $integration->updateQuietly(['data' => new SpreadsheetData('https://google.com', 'sp_test', [
        ['id' => 'name', 'name' => 'Name'],
        ['id' => null, 'kind' => 'submitted_at', 'name' => 'Submitted at (UTC)', 'sheet_id' => 5],
    ])]);
    $requests = [];
    $google = mockSheetsClient([
        timestampWorksheet($integration, title: 'New title', precedingSheets: [['properties' => ['sheetId' => 8, 'title' => 'Before rename']]]),
        sheetResponse(), sheetResponse(),
    ], $requests);

    (new SpreadsheetManager($google, $integration))->submit(['name' => 'New'], '2026-12-09T08:30:00Z');

    assertCount(3, $requests);
    assertEquals(['sheetId' => 5, 'startRowIndex' => 0, 'endRowIndex' => 1], sheetPayload($requests, 0)['dataFilters'][0]['gridRange']);
    assertSame("'New title'!A1:B1", sheetPayload($requests, 1)['data'][0]['range']);
    expect(urldecode($requests[2]['request']->getUri()->getPath()))->toContain("'New title'!A1:B1");
});

test('fails before writing if a user moves or removes the timestamp column', function (?int $markerColumn, string $message) {
    [, $integration] = submittedSheetFixture($this, $this->createUser());
    $integration->updateQuietly(['data' => new SpreadsheetData('https://google.com', 'sp_test', [
        ['id' => 'name', 'name' => 'Name'],
        ['id' => null, 'kind' => 'submitted_at', 'name' => 'Submitted at (UTC)', 'sheet_id' => 5],
    ])]);
    $requests = [];
    $manager = new SpreadsheetManager(mockSheetsClient([
        timestampWorksheet($integration, markerColumn: $markerColumn),
    ], $requests), $integration);

    expect(fn () => $manager->submit(['name' => 'New'], '2026-12-09T08:30:00Z'))->toThrow(RuntimeException::class, $message);
    assertCount(1, $requests);
})->with([
    'moved' => [2, 'The Google Sheets submission date column has been moved.'],
    'removed' => [null, 'The Google Sheets submission date column could not be found.'],
]);

test('recovers new worksheet setup on submission when the original Google response was lost', function () {
    [$form, $integration] = submittedSheetFixture($this, $this->createUser());
    $integration->updateQuietly(['data' => []]);
    $requests = [];
    $google = mockSheetsClient([
        sheetResponse(['spreadsheetId' => 'new_sheet', 'spreadsheetUrl' => 'https://google.com/new']),
        sheetResponse(['error' => ['message' => 'Outcome unclear']], 503),
        sheetResponse(['sheets' => [['properties' => ['sheetId' => 0, 'title' => 'Sheet1', 'gridProperties' => ['columnCount' => 26]]]]]),
        timestampWorksheet($integration, sheetId: 0, title: 'Sheet1'),
        sheetResponse(), sheetResponse(),
    ], $requests);

    expect(fn () => (new SpreadsheetManager($google, $integration))->create($form))->toThrow(\Google\Service\Exception::class);
    (new SpreadsheetManager($google, $integration->fresh()))->submit(
        ['submission_id' => 12, 'name' => 'New'],
        '2026-12-09T08:30:00Z',
        hrtime(true) / 1e9 + 2,
    );

    assertCount(6, $requests);
    assertSame([['12', 46365.35416666667, 'New']], sheetPayload($requests, 5)['values']);
});

test('uses the original completion time when a partial response is later edited', function (bool $legacy) {
    [$form, $integration] = submittedSheetFixture($this, $this->actingAsProUser());
    $requests = [];
    $responses = $legacy ? [sheetResponse(), sheetResponse()] : [
        existingSheetMetadata(), existingSheetTail(), sheetResponse(), sheetResponse(), sheetResponse(),
        timestampWorksheet($integration), sheetResponse(), sheetResponse(),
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
        assertCount(5, $requests);
        assertSame([['Completed', 46365.36458333333]], sheetPayload($requests, 4)['values']);
    }

    $this->travel(3)->hours();
    $this->putJson(route('open.forms.submissions.update', [$form, $partial->submissionId]), ['name' => 'Edited'])->assertSuccessful();

    assertCount(count($responses), $requests);
    $event = $integration->events()->latest('id')->firstOrFail();
    assertSame('success', $event->status);
    assertSame($legacy ? null : '2026-12-09T08:45:00Z', $event->data->submitted_at);
    if (!$legacy) {
        assertSame([['Edited', 46365.36458333333]], sheetPayload($requests, 7)['values']);
    }
})->with(['completed after upgrade' => false, 'completed before upgrade' => true]);
