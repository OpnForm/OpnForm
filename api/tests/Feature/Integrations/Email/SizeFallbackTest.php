<?php

use App\Events\Models\FormIntegrationsEventCreated;
use App\Service\Integrations\EmailDeliveryTracker;
use App\Service\Pdf\PdfCacheService;
use GuzzleHttp\Psr7\Response;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\AbstractStream;
use Tests\TestHelpers\SendsFormEmails;

uses(SendsFormEmails::class);

it('retries only the recipient explicitly rejected for size and correlates later SES delivery', function (array $refusal): void {
    $this->responses = [null, $refusal];
    $event = $this->deliver(['send_to' => "first@example.com\nsecond@example.com"]);
    $recipients = (array) $event->data->email->recipients;
    $secondId = array_key_last($recipients);
    $second = $recipients[$secondId];
    expect($this->requests)->toHaveCount(3)
        ->and($event->status)->toBe('accepted')
        ->and($recipients[array_key_first($recipients)]->provider_message_id)->toBe('accepted-1')
        ->and($second->size_fallback->cause)->toBe('provider')
        ->and($second->size_fallback->original_bytes)->toBe(strlen($this->requests[1]))
        ->and($second->mime_bytes)->toBe(strlen($this->requests[2]))
        ->and($second->linked_images)->toBe(1)
        ->and($second->provider_message_id)->toBe('accepted-3')
        ->and(json_encode($event->data))->not->toContain('private diagnostic', 'signature=');
    expect($this->requests[1])->toContain('To: second@example.com', 'Content-Type: image/jpeg', 'X-Form-Email-Recipient-ID: '.$secondId);
    expect(quoted_printable_decode($this->requests[2]))
        ->toContain('To: second@example.com', 'X-Form-Email-Recipient-ID: '.$secondId, 'photo.jpg', 'signature=')
        ->not->toContain('Content-Type: image/jpeg', 'cid:');
    Event::assertNotDispatched(FormIntegrationsEventCreated::class);

    app(EmailDeliveryTracker::class)->feedback([
        'notificationType' => 'Delivery',
        'mail' => ['messageId' => 'accepted-3', 'headers' => [
            ['name' => 'X-Form-Email-Event-ID', 'value' => $event->tracking_id],
            ['name' => 'X-Form-Email-Recipient-ID', 'value' => $secondId],
        ]],
        'delivery' => ['recipients' => ['second@example.com']],
    ]);
    $updated = data_get($event->fresh()->data, 'email.recipients.'.$secondId);
    expect($updated->status)->toBe('delivered')->and($updated->size_fallback->cause)->toBe('provider');
})->with([
    'SES error' => [['code' => 'InvalidParameterValue', 'message' => 'Message length is more than 10485760 bytes long: 12345678']],
    'HTTP payload too large' => [['response' => new Response(413)]],
]);

it('ends a repeated size rejection after two sends and reports one failure', function (): void {
    $this->responses = array_fill(0, 2, ['code' => 'MessageRejected', 'message' => 'Message too large']);
    $event = $this->deliver();
    $recipient = array_values((array) $event->data->email->recipients)[0];
    expect($this->requests)->toHaveCount(2)
        ->and($event->status)->toBe('error')
        ->and($recipient->reason_code)->toBe('MessageTooLarge')
        ->and($recipient->status)->toBe('rejected')
        ->and($recipient->size_fallback->cause)->toBe('provider')
        ->and($recipient->linked_images)->toBe(1)
        ->and($recipient->mime_bytes)->toBe(strlen($this->requests[1]))
        ->and($recipient->provider_message_id ?? null)->toBeNull()
        ->and($event->data->email->failure_notification_attempted)->toBeTrue();
});

it('retries only explicit SMTP size rejections', function (string $reply, bool $retry): void {
    $stream = Mockery::mock(AbstractStream::class);
    $stream->shouldReceive('initialize', 'terminate', 'flush')->andReturnNull();
    $stream->shouldReceive('getDebug')->andReturn('');
    $stream->shouldReceive('hasPendingData')->andReturnFalse();
    $wire = '';
    $stream->shouldReceive('write')->andReturnUsing(function ($bytes) use (&$wire): void {
        $wire .= $bytes;
    });
    $replies = ['220 ready', '250 hello', '250 sender', '250 recipient', '354 data', $reply, '250 reset'];
    if ($retry) {
        array_push($replies, '250 pong', '250 sender', '250 recipient', '354 data', '250 accepted');
    }
    $replies[] = '221 goodbye';
    $stream->shouldReceive('readLine')->andReturn(...$replies);
    $smtp = new SmtpTransport($stream);
    config(['mail.default' => 'smtp']);
    Mail::extend('smtp', fn (): SmtpTransport => $smtp);
    Mail::purge('smtp');
    $event = $this->deliver();
    $smtp->stop();

    $recipient = array_values((array) $event->data->email->recipients)[0];
    expect(substr_count($wire, "DATA\r\n"))->toBe($retry ? 2 : 1)
        ->and(substr_count($wire, 'Content-Type: image/jpeg'))->toBe(1)
        ->and(isset($recipient->size_fallback))->toBe($retry)
        ->and($recipient->status)->toBe($retry ? 'accepted' : 'unknown');
})->with([
    'SES SMTP' => ['552 Message is too long.', true],
    'enhanced size response' => ['552 5.3.4 Exceeded storage allocation', true],
    'recipient size limit' => ['550 5.2.3 Recipient message length limit exceeded', true],
    'full mailbox' => ['552 5.2.2 Mailbox full', false],
    'unknown recipient' => ['550 5.1.1 Mailbox not found', false],
    'host contains size code' => ['550 5.7.1 Client host [192.5.3.4] blocked', false],
    'recipient contains size code' => ['550 5.1.1 user-5.2.3@example.test unknown', false],
    'contradictory status' => ['552 5.2.2 Mailbox full. Message too large for remaining quota', false],
]);

it('never replays ambiguous failures or a message already using only links', function (array $error, bool $embed, string $status): void {
    $this->responses = [$error];
    $event = $this->deliver(['embed_uploaded_images' => $embed]);
    $recipient = array_values((array) $event->data->email->recipients)[0];
    expect($this->requests)->toHaveCount(1)
        ->and($recipient->status)->toBe($status)
        ->and(isset($recipient->size_fallback))->toBeFalse();
})->with([
    'timeout' => [['connection_error' => true, 'message' => 'Connection timed out'], true, 'unknown'],
    'sender identity' => [['code' => 'MessageRejected', 'message' => 'Email address is not verified.'], true, 'rejected'],
    'links only' => [['code' => 'MessageRejected', 'message' => 'Message too large'], false, 'rejected'],
]);

it('records a cancelled notification without sending or retrying it', function (): void {
    Event::listen(NotificationSending::class, static fn (): bool => false);

    $event = $this->deliver();

    $recipient = collect($event->data->email->recipients)->sole();
    expect($recipient->status)->toBe('blocked')
        ->and($recipient->reason)->toContain('cancelled')
        ->and($recipient->size_fallback ?? null)->toBeNull()
        ->and($this->requests)->toBeEmpty();
});

it('skips a queued notification for a submission that was deleted before delivery', function (): void {
    $submission = $this->form->submissions()->create(['data' => ['photos' => [$this->photo]]]);
    $submission->deleteQuietly();
    $this->mock(PdfCacheService::class)->shouldNotReceive('getOrGenerateFromTemplate');
    Storage::shouldReceive('readStream')->never();

    $event = $this->deliver(['pdf_template_ids' => [1]], ['submission_id' => $submission->id]);

    expect($event->status)->toBe('skipped')
        ->and($event->data->email->reason)->toContain('submission no longer exists')
        ->and((array) $event->data->email->recipients)->toBeEmpty()
        ->and($this->requests)->toBeEmpty();
});
