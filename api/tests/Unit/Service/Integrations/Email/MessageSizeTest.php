<?php

use App\Service\Integrations\Email\MessageSize;
use App\Service\Integrations\Email\TransportSizeLimit;
use Illuminate\Foundation\Testing\TestCase;
use Symfony\Component\Mime\Email;
use Symfony\Component\Process\Process;
use Tests\TestHelpers\MemoryHeadroom;

uses(TestCase::class);

it('applies each SES API quota only to its own transport', function (): void {
    foreach (['ses' => 10, 'ses-v2' => 40] as $transport => $mebibytes) {
        $limit = $mebibytes * 1024 * 1024;
        expect(TransportSizeLimit::exceededBy($transport, $limit))->toBeFalse()
            ->and(TransportSizeLimit::exceededBy($transport, $limit + 1))->toBeTrue();
    }

    foreach (['smtp', 'custom_smtp', null] as $transport) {
        expect(TransportSizeLimit::exceededBy($transport, 41 * 1024 * 1024))->toBeFalse();
    }
});

it('allows a large base64 editor image when there is room to encode and send it', function (string $transport): void {
    $size = new MessageSize();
    MemoryHeadroom::with(80, function () use ($size, $transport): void {
        $html = '<img src="data:image/jpeg;base64,'.str_repeat('QUJD', 2_054_000).'">';
        $email = (new Email())->from('sender@example.com')->to('person@example.com')->html($html);
        $size->check($email, $transport);
    });

    expect($size->exceededLimit)->toBeNull()
        ->and($size->bytes)->toBeGreaterThan(8_000_000)->toBeLessThan(10 * 1024 * 1024);
})->with(['smtp', 'ses']);

it('guards memory before encoding each part of the email', function (string $part): void {
    // Run in a child so a regression in the allocation guard cannot kill the suite.
    $script = <<<'PHP'
        require 'vendor/autoload.php';
        $email = (new Symfony\Component\Mime\Email())->from('sender@example.com')->to('person@example.com');
        match ($argv[1]) {
            'pdf' => $email->text('test')->attach(str_repeat('p', 5_700_000), 'file.pdf', 'application/pdf'),
            'text' => $email->text(str_repeat('=', 3_000_000)),
            'html' => $email->html(str_repeat('=', 3_000_000)),
            'line breaks' => $email->text(str_repeat("\n", 3_000_000)),
        };
        $size = new App\Service\Integrations\Email\MessageSize();
        $headroom = match ($argv[1]) {
            'pdf' => 20, 'line breaks' => 40, default => 6,
        };
        ini_set('memory_limit', (string) (memory_get_usage(true) + $headroom * 1024 * 1024));
        try {
            $size->check($email, 'ses');
        } catch (LengthException) {
            echo json_encode([$size->hasAttachments, $size->exceededLimit, $size->bytes]);
        }
        PHP;
    $process = new Process([PHP_BINARY, '-r', $script, '--', $part], base_path());
    $process->mustRun();
    expect(json_decode($process->getOutput(), true))->toBe([$part === 'pdf', 'memory', null]);
})->with(['pdf', 'text', 'html', 'line breaks']);
