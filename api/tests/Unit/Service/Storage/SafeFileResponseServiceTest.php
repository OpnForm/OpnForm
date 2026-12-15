<?php

use App\Service\Storage\SafeFileResponseService;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class);

it('serves audio assets inline', function (): void {
    $stream = fopen('php://temp', 'r+');
    fwrite($stream, 'audio content');
    rewind($stream);

    Storage::shouldReceive('readStream')
        ->once()
        ->with('forms/assets/podcast.mp3')
        ->andReturn($stream);
    Storage::shouldReceive('mimeType')
        ->once()
        ->with('forms/assets/podcast.mp3')
        ->andReturn('audio/mpeg');

    $response = app(SafeFileResponseService::class)->serve('forms/assets/podcast.mp3', 'podcast.mp3');

    expect($response->headers->get('Content-Type'))->toBe('audio/mpeg');
    expect($response->headers->get('Content-Disposition'))->toBeNull();

    fclose($stream);
});

it('returns a 404 before streaming a missing file', function (): void {
    Storage::fake('local');

    expect(fn (): \Symfony\Component\HttpFoundation\StreamedResponse => app(SafeFileResponseService::class)->serve('missing.pdf'))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class, 'File not found.');
});
