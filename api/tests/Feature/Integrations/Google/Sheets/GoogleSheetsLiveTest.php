<?php

use App\Integrations\Google\Google;
use App\Models\Integration\FormIntegration;
use App\Models\OAuthProvider;
use Google\Service\Sheets;
use Illuminate\Support\Facades\Mail;

test('reads back one row per new submission from a disposable Google spreadsheet', function (): void {
    Mail::fake();
    $user = $this->createUser();
    $properties = [
        ['id' => 'name', 'name' => 'Name', 'type' => 'text'],
        ['id' => 'choice', 'name' => 'Choice', 'type' => 'select', 'select' => [
            'options' => [['id' => 'Green', 'name' => 'Green']],
        ]],
    ];
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'title' => 'OpnForm Google Sheets regression test',
        'properties' => $properties,
    ]);
    $provider = OAuthProvider::factory()->for($user)->create();
    $integration = FormIntegration::factory()->for($form)->for($provider, 'provider')->createQuietly([
        'integration_id' => 'google_sheets',
        'data' => [],
    ]);
    app()->bind(Google::class, function ($app, array $parameters): Google {
        $integration = $parameters['formIntegration'];
        $integration->provider->access_token = trim(file_get_contents(getenv('OPNFORM_SHEETS_TEST_TOKEN_FILE')));
        $integration->provider->refresh_token = '';

        return new Google($integration);
    });
    $google = app(Google::class, ['formIntegration' => $integration]);

    try {
        $spreadsheet = $google->sheets()->create($form);
        $values = (new Sheets($google->getClient()))->spreadsheets_values;
        $expectedRows = [];
        foreach (['Name', 'Name (renamed)'] as $index => $label) {
            $properties[0]['name'] = $label;
            $form->update(['properties' => $properties]);
            $name = 'Example ' . $index;
            $this->postJson(route('forms.answer', $form->slug), ['name' => $name, 'choice' => 'Green'])->assertSuccessful();

            $submission = $form->submissions()->latest('id')->firstOrFail();
            $expectedRows[] = [(string) $submission->id, $name, 'Green'];
            $event = $integration->events()->where('data->submission_id', $submission->id)->sole();
            expect($event->status)->toBe('success', $event->data->message ?? '');

            $rows = $values->get($spreadsheet->getSpreadsheetId(), 'Sheet1!A:D')->getValues();
            expect(array_shift($rows))->toBe(['Submission ID', 'Submitted at (UTC)', $label, 'Choice']);
            foreach ($rows as $row) {
                expect($row[1])->not->toBeEmpty();
            }
            expect(array_map(fn (array $row): array => [$row[0], $row[2], $row[3]], $rows))->toBe($expectedRows);
        }
    } finally {
        if ($id = $integration->fresh()->data->spreadsheet_id ?? null) {
            $response = $google->getClient()->authorize()->patch('https://www.googleapis.com/drive/v3/files/' . rawurlencode($id), [
                'json' => ['trashed' => true],
            ]);
            expect($response->getStatusCode())->toBeBetween(200, 299, 'Could not move the test spreadsheet to the trash.');
        }
    }
})->skip(fn (): bool => !getenv('OPNFORM_SHEETS_TEST_TOKEN_FILE'), 'Requires a test account access token with the drive.file scope.');
