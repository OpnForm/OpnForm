<?php

use App\Events\Forms\FormSubmitted;
use App\Events\Models\FormIntegrationsEventCreated;
use App\Integrations\Handlers\EmailIntegration;
use App\Models\Integration\FormIntegration;
use App\Models\Integration\FormIntegrationsEvent;
use App\Models\PdfTemplate;
use App\Service\Integrations\Email\EmailSizeException;
use App\Service\Integrations\Email\MessageSize;
use App\Service\Integrations\EmailDeliveryTracker;
use App\Service\Pdf\PdfCacheService;
use App\Service\Storage\FileUploadPathService;
use Aws\Exception\AwsException;
use Aws\Result;
use Aws\Ses\SesClient;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Transport\SesTransport;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\AbstractStream;
use Symfony\Component\Mime\Email;

beforeEach(function (): void {
    // ParaTest workers arrive with different amounts of the PHP memory limit already in use.
    $this->originalLimit = ini_set('memory_limit', (string) (memory_get_usage(true) + 128 * 1024 * 1024));
    Storage::fake('local');
    $user = $this->actingAsProUser();
    $this->form = $this->createForm($user, $this->createUserWorkspace($user), [
        'properties' => [['id' => 'photos', 'name' => 'Photos', 'type' => 'files']],
    ]);
    $this->photo = 'photo_'.Str::uuid().'.jpg';
    ob_start();
    imagejpeg(imagecreatetruecolor(400, 300));
    $this->jpeg = ob_get_clean();
    Storage::put(FileUploadPathService::getFileUploadPath($this->form->id, $this->photo), $this->jpeg);
    Event::fake([FormIntegrationsEventCreated::class]);
    Event::forget(MessageSending::class);

    // Keep Laravel's SES transport and inspect exactly what reaches the SDK.
    $this->requests = [];
    $this->responses = [];
    $ses = new SesClient([
        'version' => 'latest', 'region' => 'eu-west-2', 'retries' => 0,
        'credentials' => ['key' => 'local', 'secret' => 'local'],
        'handler' => function ($command): PromiseInterface {
            $this->requests[] = (string) $command['RawMessage']['Data'];
            $error = array_shift($this->responses);
            return $error
                ? Create::rejectionFor(new AwsException('private diagnostic', $command, $error))
                : Create::promiseFor(new Result(['MessageId' => 'accepted-'.count($this->requests)]));
        },
    ]);
    config(['mail.default' => 'ses']);
    Mail::extend('ses', fn (): SesTransport => new SesTransport($ses));
    Mail::purge('ses');
});

afterEach(function (): void {
    $this->requests = [];
    gc_collect_cycles();
    gc_mem_caches();
    ini_set('memory_limit', $this->originalLimit);
});

function setPhotoMemoryHeadroom(int $mib): void
{
    gc_collect_cycles();
    gc_mem_caches();
    ini_set('memory_limit', (string) (memory_get_usage(true) + $mib * 1024 * 1024));
}

function sendPhotoNotification(array $settings = [], array $data = []): FormIntegrationsEvent
{
    $form = test()->form;
    $integration = FormIntegration::createQuietly([
        'form_id' => $form->id, 'integration_id' => 'email', 'status' => 'active',
        'data' => $settings + [
            'send_to' => 'first@example.com', 'sender_name' => 'Test', 'subject' => 'New submission',
            'email_content' => 'Photos below', 'include_submission_data' => true, 'embed_uploaded_images' => true,
        ],
    ]);
    $event = new FormSubmitted($form, $data + ['photos' => [test()->photo]]);
    return (new EmailIntegration($event, $integration, []))->run();
}

function sendPhotoReport(int $size, array $settings = [], int $recipients = 1): FormIntegrationsEvent
{
    $form = test()->form;
    $submission = $form->submissions()->create(['data' => []]);
    $template = PdfTemplate::create([
        'form_id' => $form->id, 'name' => 'Report', 'filename' => 'report.pdf', 'original_filename' => 'report.pdf',
        'file_path' => 'report.pdf', 'file_size' => $size, 'page_count' => 1,
    ]);
    Storage::put('generated.pdf', str_pad('%PDF-original', $size, 'p'));
    test()->mock(PdfCacheService::class)->shouldReceive('getOrGenerateFromTemplate')->times($recipients)->andReturn('generated.pdf');

    return sendPhotoNotification($settings + ['pdf_template_ids' => [$template->id]], ['submission_id' => $submission->id]);
}

it('sends two 6 MiB photos as previews linked to the unchanged originals', function (): void {
    $photos = [$this->photo, 'another_'.Str::uuid().'.jpg'];
    $original = str_pad($this->jpeg, 6 * 1024 * 1024, "\0");
    foreach ($photos as $name) {
        Storage::put(FileUploadPathService::getFileUploadPath($this->form->id, $name), $original);
    }

    $event = sendPhotoNotification(data: ['photos' => $photos]);
    expect($event->status)->toBe('accepted')
        ->and($this->requests)->toHaveCount(1)
        ->and(strlen($this->requests[0]))->toBeLessThan(900_000)
        ->and(substr_count($this->requests[0], 'Content-Type: image/jpeg'))->toBe(2);

    $html = html_entity_decode(quoted_printable_decode($this->requests[0]));
    preg_match_all('~href="([^"]+/submissions/file/[^"]+)"~', $html, $matches);
    $links = array_unique($matches[1]);
    expect($links)->toHaveCount(2);
    foreach ($links as $url) {
        expect(hash('sha256', $this->get($url)->assertOk()->streamedContent()))->toBe(hash('sha256', $original));
    }
});

it('budgets encoded images together and keeps every filename linked', function (int $headroom, int $expected): void {
    $photos = [];
    foreach (range(1, 21) as $index) {
        $name = 'photo-'.$index.'_'.Str::uuid().'.jpg';
        Storage::put(FileUploadPathService::getFileUploadPath($this->form->id, $name), str_pad($this->jpeg, 290_000, "\0"));
        $photos[] = $name;
    }

    setPhotoMemoryHeadroom($headroom);
    sendPhotoNotification(data: ['photos' => $photos]);
    $raw = $this->requests[0];
    $html = quoted_printable_decode(strstr($raw, 'Content-Type: image/jpeg', true) ?: $raw);
    expect($this->requests)->toHaveCount(1)
        ->and(strlen($raw))->toBeLessThanOrEqual(8_000_000)
        ->and(substr_count($raw, 'Content-Type: image/jpeg'))->toBe($expected)
        ->and($html)->toContain('photo-20.jpg', 'photo-21.jpg');
})->with([
    'normal worker' => [128, 19],
    'low memory worker' => [32, 0],
]);

it('drops only previews before sending when the rendered body and PDF exhaust the budget', function (): void {
    $this->responses = [['code' => 'MessageRejected', 'message' => 'Message too large']];
    $event = sendPhotoReport(5_700_000, ['email_content' => str_repeat('Text ', 25_000)]);

    expect($this->requests)->toHaveCount(1)
        ->and($this->requests[0])->toContain('Content-Type: application/pdf')
        ->not->toContain('Content-Type: image/jpeg', 'cid:')
        ->and(collect($event->data->email->recipients)->sole()->reason_code)->toBe('MessageTooLarge');
});

it('still sends a PDF above the preview budget when it fits SES', function (): void {
    $event = sendPhotoReport(6_160_000);
    expect($event->status)->toBe('accepted')
        ->and($this->requests)->toHaveCount(1)
        ->and(strlen($this->requests[0]))->toBeGreaterThan(8_000_000)
        ->and($this->requests[0])->toContain('Content-Type: application/pdf')
        ->not->toContain('Content-Type: image/jpeg', 'cid:');
});

it('leaves room for the first SES request when only the PDF fits', function (int $pdfSize, int $available, int $blockedSize, int $limited): void {
    $transport = Mail::mailer()->getSymfonyTransport();
    $message = (new Email())->from('a@example.test')->to('b@example.test')->html('Report')
        ->attach(str_repeat('p', $pdfSize), 'report.pdf', 'application/pdf');
    $withPreview = clone $message;
    $withPreview->embed(str_pad($this->jpeg, 290_000), 'photo.jpg', 'image/jpeg');
    $blocked = (new Email())->from('a@example.test')->to('b@example.test')->html('Report')
        ->attach(str_repeat('p', $blockedSize), 'report.pdf', 'application/pdf');

    setPhotoMemoryHeadroom($available);
    MessageSize::checkSesAttachments($message, $pdfSize);
    expect(MessageSize::fitsWithPreviews($withPreview))->toBeFalse();
    $transport->send($message);
    expect($this->requests)->toHaveCount(1);

    setPhotoMemoryHeadroom($limited);
    expect(function () use ($blocked, $blockedSize): void {
        MessageSize::checkSesAttachments($blocked, $blockedSize);
    })->toThrow(EmailSizeException::class, 'too little memory');
})->with([
    'large MIME parts' => [4_000_000, 37, 4_000_000, 35],
    'small MIME parts' => [460_000, 9, 750_000, 9],
]);

it('reports a PDF that cannot be sent before the SES SDK builds the request', function (int $bytes, int $headroom, string $reason): void {
    setPhotoMemoryHeadroom($headroom);
    $event = sendPhotoReport($bytes, ['embed_uploaded_images' => false]);

    $recipient = collect($event->data->email->recipients)->sole();
    expect($this->requests)->toBeEmpty()
        ->and($event->status)->toBe('error')
        ->and($recipient->status)->toBe('blocked')
        ->and($recipient->reason_code)->toBe($reason)
        ->and($recipient->reason)->toContain('PDF');
})->with([
    'SES hard limit' => [13_600_000, 48, 'MessageTooLarge'],
    'low memory worker' => [7_000_000, 48, 'EmailMemoryLimit'],
]);

it('retries only the rejected recipient with the same PDF, signed URL and tracking headers', function (): void {
    $this->responses = [['code' => 'InvalidParameterValue', 'message' => 'Message length is more than 10485760 bytes long']];
    $event = sendPhotoReport(strlen('%PDF-original'), ['send_to' => "first@example.com\nsecond@example.com"], recipients: 2);
    $recipients = (array) $event->data->email->recipients;
    $firstId = array_key_first($recipients);
    $first = $recipients[$firstId];
    expect($this->requests)->toHaveCount(3)
        ->and($event->status)->toBe('accepted')
        ->and($first->provider_message_id)->toBe('accepted-2')
        ->and($first->image_fallback)->toBe('MessageTooLarge')
        ->and($this->requests[0])->toContain('Content-Type: image/jpeg')
        ->and($this->requests[1])->not->toContain('Content-Type: image/jpeg', 'cid:')
        ->and($this->requests[2])->toContain('To: second@example.com', 'Content-Type: image/jpeg');

    $original = quoted_printable_decode($this->requests[0]);
    preg_match('~href="([^"]+/submissions/file/[^"]+)"~', $original, $match);
    expect($match[1])->toContain('signature=');
    foreach (array_slice($this->requests, 0, 2) as $raw) {
        expect($raw)->toContain(
            'To: first@example.com',
            'X-Form-Email-Event-ID: '.$event->tracking_id,
            'X-Form-Email-Recipient-ID: '.$firstId,
            'Content-Type: application/pdf',
            base64_encode('%PDF-original')
        )
            ->and(quoted_printable_decode($raw))->toContain($match[1], 'Photos below');
    }
    Event::assertNotDispatched(FormIntegrationsEventCreated::class);
});

it('reports a repeated size refusal once and never retries ambiguous errors or links', function (array $error, bool $embed, int $attempts, string $status): void {
    $this->responses = [$error, $error];
    $event = sendPhotoNotification(['embed_uploaded_images' => $embed]);
    $recipient = collect($event->data->email->recipients)->sole();
    expect($this->requests)->toHaveCount($attempts)
        ->and($recipient->status)->toBe($status)
        ->and(json_encode($recipient))->not->toContain('private diagnostic');
    if ($attempts === 2) {
        expect($recipient->reason_code)->toBe('MessageTooLarge')
            ->and($event->status)->toBe('error')
            ->and($event->data->email->failure_notification_attempted)->toBeTrue();
    }
})->with([
    'size' => [['code' => 'MessageRejected', 'message' => 'Message too large'], true, 2, 'rejected'],
    'payload' => [['response' => new Response(413)], true, 2, 'rejected'],
    'timeout' => [['connection_error' => true, 'message' => 'Connection timed out'], true, 1, 'unknown'],
    'sender' => [['code' => 'MessageRejected', 'message' => 'Email address is not verified.'], true, 1, 'rejected'],
    'links' => [['code' => 'MessageRejected', 'message' => 'Message too large'], false, 1, 'rejected'],
]);

it('does not retry after receiving delivery feedback', function (): void {
    Event::listen(MessageSending::class, function (MessageSending $event): void {
        $headers = $event->message->getHeaders();
        app(EmailDeliveryTracker::class)->feedback([
            'notificationType' => 'Delivery',
            'mail' => ['messageId' => 'accepted', 'headers' => [
                ['name' => 'X-Form-Email-Event-ID', 'value' => $headers->get('X-Form-Email-Event-ID')->getBodyAsString()],
                ['name' => 'X-Form-Email-Recipient-ID', 'value' => $headers->get('X-Form-Email-Recipient-ID')->getBodyAsString()],
            ]],
            'delivery' => ['recipients' => ['first@example.com']],
        ]);
    });
    $this->responses = [['code' => 'MessageRejected', 'message' => 'Message too large']];

    expect(sendPhotoNotification()->status)->toBe('delivered')
        ->and($this->requests)->toHaveCount(1);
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
    $event = sendPhotoNotification();
    $smtp->stop();

    $recipient = collect($event->data->email->recipients)->sole();
    expect(substr_count($wire, "DATA\r\n"))->toBe($retry ? 2 : 1)
        ->and(substr_count($wire, 'Content-Type: image/jpeg'))->toBe(1)
        ->and(isset($recipient->image_fallback))->toBe($retry)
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

it('falls back to the original link when the uploaded image cannot be resized', function (): void {
    $truncated = str_pad(substr($this->jpeg, 0, 200), 350_000, "\0");
    Storage::put(FileUploadPathService::getFileUploadPath($this->form->id, $this->photo), $truncated);

    expect(sendPhotoNotification()->status)->toBe('accepted')
        ->and(quoted_printable_decode($this->requests[0]))->toContain('photo.jpg', 'signature=')
        ->not->toContain('Content-Type: image/jpeg', 'cid:');
});
