<?php

use App\Http\Controllers\Forms\FormController;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

it('rejects html uploads in the temp upload endpoint', function (): void {
    Storage::fake();

    $response = $this->post('/upload-file', [
        'file' => UploadedFile::fake()->createWithContent('evil.html', '<html><script>alert(1)</script></html>'),
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors('file');
});

it('rejects xml uploads in the temp upload endpoint', function (): void {
    Storage::fake();

    $response = $this->post('/upload-file', [
        'file' => UploadedFile::fake()->createWithContent('evil.xml', '<?xml version="1.0"?><root><script/></root>'),
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors('file');
});

it('sanitizes svg uploads before storing them in temporary storage', function (): void {
    Storage::fake();

    $response = $this->post('/upload-file', [
        'file' => UploadedFile::fake()->createWithContent('evil.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><rect width="5" height="5"/></svg>'),
    ]);

    $response->assertCreated();

    $storedContents = Storage::get($response->json('key'));
    expect($storedContents)
        ->not->toContain('<script')
        ->toContain('<svg');
});

it('rejects blocked active content when moving temp files to public assets', function (): void {
    Storage::fake();

    $uuid = (string) Str::uuid();
    Storage::put('tmp/' . $uuid, '<html><script>alert(1)</script></html>');

    $response = $this->postJson('/open/forms/assets/upload', [
        'url' => 'evil_' . $uuid . '.html',
        'type' => 'files',
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors('url');
});

it('rejects upload names with path separators without moving the temporary file', function (string $separator): void {
    Storage::fake();

    $uuid = (string) Str::uuid();
    $temporaryPath = 'tmp/' . $uuid;
    Storage::put($temporaryPath, 'safe file');

    $this->postJson('/open/forms/assets/upload', [
        'url' => 'folder' . $separator . 'asset_' . $uuid . '.txt',
    ])->assertUnprocessable()->assertJsonValidationErrors('url');

    expect(Storage::allFiles())->toBe([$temporaryPath]);
})->with([
    'forward slash' => ['/'],
    'backslash' => ['\\'],
]);

it('sanitizes svg files when moving them to public assets', function (): void {
    Storage::fake();

    $uuid = (string) Str::uuid();
    Storage::put('tmp/' . $uuid, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><rect width="5" height="5"/></svg>');

    $response = $this->postJson('/open/forms/assets/upload', [
        'url' => 'evil_' . $uuid . '.svg',
        'type' => 'files',
    ]);

    $response->assertOk();

    $storedContents = Storage::get(FormController::ASSETS_UPLOAD_PATH . '/evil_' . $uuid . '.svg');
    expect($storedContents)
        ->not->toContain('<script')
        ->toContain('<svg');
});

it('returns an absolute asset url built from the configured app url', function (): void {
    Storage::fake();
    config(['app.url' => 'https://forms.example.test']);

    $uuid = (string) Str::uuid();
    Storage::put('tmp/' . $uuid, 'safe file');

    $response = $this->postJson('/open/forms/assets/upload', [
        'url' => 'asset_' . $uuid . '.txt',
        'type' => 'files',
    ]);

    $response->assertOk();

    $expectedUrl = 'https://forms.example.test/forms/assets/asset_' . $uuid . '.txt';
    expect($response->json('url'))
        ->toBe($expectedUrl)
        ->toStartWith('https://forms.example.test/')
        ->not->toContain('http:/forms');
});

it('returns an app.url based asset url when the request host is unreliable behind a proxy', function (): void {
    Storage::fake();
    config(['app.url' => 'https://forms.example.test']);

    $uuid = (string) Str::uuid();
    Storage::put('tmp/' . $uuid, 'safe file');

    // Reproduce the #1293 scenario: the incoming request reaches the app
    // through a reverse proxy whose HTTP_HOST is empty or malformed, so
    // route()-derived hosts are unreliable.
    $response = $this->withServerVariables(['HTTP_HOST' => 'internal:8080'])->postJson('/open/forms/assets/upload', [
        'url' => 'asset_' . $uuid . '.txt',
        'type' => 'files',
    ]);

    $response->assertOk();

    $expectedUrl = 'https://forms.example.test/forms/assets/asset_' . $uuid . '.txt';
    expect($response->json('url'))
        ->toBe($expectedUrl)
        ->toStartWith('https://forms.example.test/')
        ->not->toContain('internal:8080')
        ->not->toContain('http:/forms');
});

it('throttles the unauthenticated upload endpoints without triple-counting a request', function (): void {
    Storage::fake();
    config([
        'opnform.public_uploads.rate_limit.per_minute' => 10,
        'opnform.public_uploads.rate_limit.per_hour' => 30,
    ]);
    $this->withMiddleware(ThrottleRequests::class);
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);

    for ($attempt = 0; $attempt < 10; $attempt++) {
        $response = $this->post('/upload-file', [
            'file' => UploadedFile::fake()->createWithContent('note-' . $attempt . '.txt', 'ok'),
        ]);

        $response->assertCreated();
    }

    $this->post('/upload-file', [
        'file' => UploadedFile::fake()->createWithContent('note-throttled.txt', 'ok'),
    ])->assertStatus(429);

    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11']);

    for ($attempt = 0; $attempt < 10; $attempt++) {
        $uuid = (string) Str::uuid();
        Storage::put('tmp/' . $uuid, 'safe file');

        $response = $this->postJson('/open/forms/assets/upload', [
            'url' => 'asset_' . $uuid . '.txt',
            'type' => 'files',
        ]);

        $response->assertOk();
    }

    $uuid = (string) Str::uuid();
    Storage::put('tmp/' . $uuid, 'safe file');

    $this->postJson('/open/forms/assets/upload', [
        'url' => 'asset_' . $uuid . '.txt',
        'type' => 'files',
    ])->assertStatus(429);
});

it('keeps public upload endpoint rate limit buckets separate for the same client', function (): void {
    Storage::fake();
    config([
        'opnform.public_uploads.rate_limit.per_minute' => 10,
        'opnform.public_uploads.rate_limit.per_hour' => 30,
    ]);
    $this->withMiddleware(ThrottleRequests::class);
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.12']);

    for ($attempt = 0; $attempt < 10; $attempt++) {
        $response = $this->post('/upload-file', [
            'file' => UploadedFile::fake()->createWithContent('note-' . $attempt . '.txt', 'ok'),
        ]);

        $response->assertCreated();
    }

    $uuid = (string) Str::uuid();
    Storage::put('tmp/' . $uuid, 'safe file');

    $this->postJson('/open/forms/assets/upload', [
        'url' => 'asset_' . $uuid . '.txt',
        'type' => 'files',
    ])->assertOk();
});

it('accepts a joined emoji in an original asset name and stores the sanitized key', function (): void {
    Storage::fake();
    $uuid = (string) Str::uuid();
    Storage::put('tmp/' . $uuid, 'safe file');
    $this->postJson('/open/forms/assets/upload', [
        'url' => 'team-👩‍💻_' . $uuid . '.txt', 'type' => 'files',
    ])->assertOk();
    Storage::assertExists(FormController::ASSETS_UPLOAD_PATH . '/team-_' . $uuid . '.txt');
});
