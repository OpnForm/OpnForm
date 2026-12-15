<?php

use App\Http\Controllers\Forms\FormController;
use Illuminate\Support\Facades\Storage;

function pngFixture(): string
{
    return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO2Z9f8AAAAASUVORK5CYII=');
}

it('serves image assets inline with restrictive headers', function (): void {
    Storage::fake();

    $fileName = 'test_asset_' . uniqid() . '.png';
    $path = FormController::ASSETS_UPLOAD_PATH . '/' . $fileName;
    Storage::put($path, pngFixture());

    $response = $this->get(route('forms.assets.show', [$fileName]));

    $response->assertOk();
    expect(strtolower($response->headers->get('content-type')))
        ->toStartWith('image/png');
    expect($response->headers->get('content-disposition'))
        ->toBeNull();
    expect($response->headers->get('x-content-type-options'))
        ->toBe('nosniff');
    expect($response->headers->get('content-security-policy'))
        ->toContain("default-src 'none'")
        ->toContain('sandbox');
});

it('rejects invalid public asset names before accessing storage', function (string $fileName): void {
    Storage::shouldReceive('exists')->never();

    $this->getJson('/forms/assets/' . rawurlencode($fileName))
        ->assertBadRequest()
        ->assertJsonPath('message', 'File not found.');
})->with([
    'backslash' => ['folder\\image.png'],
    'control character' => ["image\t.png"],
]);

it('rejects invalid UTF-8 in the public asset route before accessing storage', function (): void {
    Storage::shouldReceive('exists')->never();

    $this->getJson('/forms/assets/' . rawurlencode("image\xFF.png"))->assertNotFound();
});

it('serves non-image public assets as attachments with restrictive headers', function (): void {
    Storage::fake();

    $fileName = 'test_asset_' . uniqid() . '.pdf';
    $path = FormController::ASSETS_UPLOAD_PATH . '/' . $fileName;
    Storage::put($path, '%PDF-1.4 test');

    $response = $this->get(route('forms.assets.show', [$fileName]));

    $response->assertOk();
    expect(strtolower($response->headers->get('content-type')))
        ->toStartWith('application/pdf');
    expect($response->headers->get('content-disposition'))
        ->toStartWith('attachment;');
    expect($response->headers->get('x-frame-options'))
        ->toBe('DENY');
});

it('serves signed local temporary files with restrictive anti-execution headers', function (): void {
    config()->set('app.url', 'https://forms.example.test');

    $path = 'tmp/' . uniqid() . '.html';
    Storage::disk('local')->put($path, '<html><script>alert(1)</script></html>');

    try {
        $signedUrl = Storage::disk('local')->temporaryUrl($path, now()->addMinute());
        expect($signedUrl)->toStartWith('https://forms.example.test/local/temp/');

        $relativeSignedUrl = parse_url($signedUrl, PHP_URL_PATH).'?'.parse_url($signedUrl, PHP_URL_QUERY);
        $response = $this
            ->withServerVariables(['HTTP_HOST' => 'self-hosted.example.test'])
            ->get($relativeSignedUrl);

        $response->assertOk();
        expect(strtolower($response->headers->get('content-type')))
            ->toStartWith('text/html');
        expect($response->headers->get('content-disposition'))
            ->toStartWith('attachment;');
        expect($response->headers->get('x-content-type-options'))
            ->toBe('nosniff');
        expect($response->headers->get('content-security-policy'))
            ->toContain("script-src 'none'")
            ->toContain('sandbox');
    } finally {
        Storage::disk('local')->delete($path);
    }
});
