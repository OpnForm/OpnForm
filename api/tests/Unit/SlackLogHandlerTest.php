<?php

use App\Logging\SlackLogHandler;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Monolog\Logger;

it('posts structured log messages with the Slack bot token', function (): void {
    $mock = new MockHandler([new Response(200, [], '{"ok":true}')]);
    $handler = new SlackLogHandler('test-token', 'logs', client: new Client(['handler' => $mock]));
    $logger = new Logger('slack', [$handler]);
    $logger->info('Form {id}', ['id' => 42, 'actions' => ['View' => 'https://example.test']]);

    $request = $mock->getLastRequest();
    $body = json_decode((string) $request->getBody(), true);
    expect((string) $request->getUri())->toBe('https://slack.com/api/chat.postMessage')
        ->and($request->getMethod())->toBe('POST')
        ->and($request->getHeaderLine('Authorization'))->toBe('Bearer test-token')
        ->and($body['channel'])->toBe('logs')
        ->and($body['text'])->toBe('Form {id}')
        ->and($body['blocks'][0]['text']['text'])->toBe('Form 42')
        ->and($body['blocks'][1]['elements'][0]['url'])->toBe('https://example.test');
});

it('keeps Slack failures out of application logs and redacts sensitive details', function (): void {
    $mock = new MockHandler([
        new Response(200, [], '{"ok":false,"error":"secret text"}'),
        new RuntimeException('test-token: secret text'),
    ]);
    $handler = new SlackLogHandler('test-token', 'logs', client: new Client(['handler' => $mock]));
    $logger = new Logger('slack', [$handler]);
    $file = tempnam(sys_get_temp_dir(), 'slack-test');
    $previous = ini_set('error_log', $file);

    try {
        $logger->error('secret text');
        $logger->error('secret text');
        expect(file_get_contents($file))->toContain('Slack did not accept', 'Slack log delivery failed')
            ->not->toContain('test-token', 'secret text');
    } finally {
        ini_set('error_log', $previous);
        unlink($file);
    }
});
