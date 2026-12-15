<?php

use App\Events\Forms\FormSubmitted;
use App\Events\Models\FormIntegrationsEventCreated;
use App\Exceptions\PdfNotSupportedException;
use App\Integrations\Handlers\EmailIntegration;
use App\Models\Forms\Form;
use App\Models\Integration\FormIntegration;
use App\Models\PdfTemplate;
use App\Notifications\Forms\FormEmailNotification;
use App\Service\Integrations\EmailDeliveryTracker;
use App\Service\Pdf\NotificationPdfStore;
use App\Service\Pdf\PdfCacheService;
use App\Service\Pdf\PdfGeneratorService;
use App\Service\Pdf\PdfImageResolver;
use App\Service\Storage\FilenameUrlEncoder;
use App\Service\Storage\FileUploadPathService;
use Aws\Exception\AwsException;
use Aws\Result;
use Aws\Ses\SesClient;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Transport\SesTransport;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\DirectoryListing;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\UnableToCheckFileExistence;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToRetrieveMetadata;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\PdfParser;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\PdfReader\PdfReader;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\AbstractStream;

function emailPdfTemplate(Form $form, string $field): PdfTemplate
{
    $source = new Fpdi();
    $source->AddPage();
    $content = $source->Output('S');
    Storage::put('pdf-templates/report.pdf', $content);

    return PdfTemplate::create([
        'form_id' => $form->id, 'name' => 'Report', 'filename' => 'report.pdf', 'original_filename' => 'report.pdf',
        'file_path' => 'pdf-templates/report.pdf', 'file_size' => strlen($content), 'page_count' => 1,
        'page_manifest' => [['id' => 'first', 'type' => 'source', 'source_page' => 1]],
        'zone_mappings' => [[
            'page_id' => 'first', 'field_id' => $field, 'x' => 10, 'y' => 10, 'width' => 50, 'height' => 50,
        ]],
    ]);
}

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('local-notifications', config('filesystems.disks.local-notifications'));
    $user = $this->actingAsProUser();
    $this->form = $this->createForm($user, $this->createUserWorkspace($user), [
        'properties' => [
            ['id' => 'photos', 'name' => 'Photos', 'type' => 'files', 'required' => false],
        ],
    ]);
    $this->photo = 'photo_'.Str::uuid().'.jpg';
    ob_start();
    imagejpeg(imagecreatetruecolor(400, 300));
    $this->jpeg = ob_get_clean();
    Storage::put(FileUploadPathService::getFileUploadPath($this->form->id, $this->photo), $this->jpeg);

    Event::forget(MessageSending::class);
    Event::fake([FormIntegrationsEventCreated::class]);
    $this->requests = [];
    $this->responses = [];
    $this->sesConfig = [
        'version' => 'latest', 'region' => 'eu-west-2', 'credentials' => ['key' => 'local', 'secret' => 'local'],
        'retries' => 0, // Count application attempts independently of the AWS SDK's connection retries.
    ];
    $ses = new SesClient($this->sesConfig + [
        'handler' => function ($command): \GuzzleHttp\Promise\PromiseInterface {
            $this->requests[] = (string) $command['RawMessage']['Data'];
            $error = array_shift($this->responses);
            if ($error) {
                return Create::rejectionFor(new AwsException('private diagnostic', $command, $error));
            }
            return Create::promiseFor(new Result(['MessageId' => 'accepted-'.count($this->requests)]));
        },
    ]);
    config(['mail.default' => 'ses']);
    Mail::extend('ses', fn (): SesTransport => new SesTransport($ses));
    Mail::purge('ses');

    $this->prepareDelivery = function (array $settings, array $data = []): EmailIntegration {
        $integration = FormIntegration::createQuietly([
            'form_id' => $this->form->id, 'integration_id' => 'email', 'status' => 'active',
            'data' => $settings + [
                'send_to' => 'first@example.com', 'sender_name' => 'Test', 'subject' => 'New submission',
                'email_content' => 'Photos attached below', 'include_submission_data' => true, 'embed_uploaded_images' => true,
            ],
        ]);
        $event = new FormSubmitted($this->form, $data + ['photos' => [$this->photo]]);
        return new EmailIntegration($event, $integration, []);
    };
    $this->deliver = fn (array $settings = [], array $data = []): \App\Models\Integration\FormIntegrationsEvent => ($this->prepareDelivery)($settings, $data)->run();

    // A busy parallel test worker may have too little memory for even a tiny preview.
    // Give ordinary cases 64 MiB free after setup. Memory-specific cases set their own headroom.
    $this->previousMemoryLimit = ini_set('memory_limit', (string) (memory_get_usage(true) + 64 * 1024 * 1024));
});

afterEach(function (): void {
    // Release captured MIME messages before restoring the worker's memory limit.
    $this->requests = [];
    gc_collect_cycles();
    gc_mem_caches();
    if (isset($this->previousMemoryLimit)) {
        ini_set('memory_limit', $this->previousMemoryLimit);
    }
});

it('sends two 6 MiB photos as previews with signed originals in a single small MIME message', function (): void {
    $photos = [$this->photo, 'another_'.Str::uuid().'.jpg'];
    foreach ($photos as $photo) {
        Storage::put(FileUploadPathService::getFileUploadPath($this->form->id, $photo), str_pad($this->jpeg, 6 * 1024 * 1024, "\0"));
    }

    $event = ($this->deliver)([], ['photos' => $photos]);
    $recipient = array_values((array) $event->data->email->recipients)[0];
    expect($event->status)->toBe('accepted')
        ->and($this->requests)->toHaveCount(1)
        ->and($recipient->mime_bytes)->toBe(strlen($this->requests[0]))->toBeLessThan(900_000)
        ->and(substr_count($this->requests[0], 'Content-Type: image/jpeg'))->toBe(2)
        ->and(quoted_printable_decode($this->requests[0]))->toContain('cid:', 'photo.jpg', 'another.jpg', 'signature=');
    foreach ($photos as $photo) {
        expect(Storage::size(FileUploadPathService::getFileUploadPath($this->form->id, $photo)))->toBe(6 * 1024 * 1024);
    }

    $html = html_entity_decode(quoted_printable_decode($this->requests[0]));
    preg_match_all('/href="([^"]+\/submissions\/file\/[^"]+)"/', $html, $matches);
    $links = array_unique($matches[1]);
    expect($links)->toHaveCount(2);
    foreach ($links as $url) {
        $response = $this->get($url)->assertOk();
        expect(strlen($response->streamedContent()))->toBe(6 * 1024 * 1024);
    }
});

it('budgets many small images together and links the excess without sending twice', function (int $headroom, int $previews): void {
    $bytes = str_pad($this->jpeg, 290_000, "\0");
    $photos = [];
    foreach (range(1, 21) as $index) {
        $name = 'photo-'.$index.'_'.Str::uuid().'.jpg';
        Storage::put(FileUploadPathService::getFileUploadPath($this->form->id, $name), $bytes);
        $photos[] = $name;
    }

    $event = withEmailMemoryHeadroom($headroom, fn (): \App\Models\Integration\FormIntegrationsEvent => ($this->deliver)([], ['photos' => $photos]));

    $recipient = array_values((array) $event->data->email->recipients)[0];
    // Only the text and HTML are quoted-printable. Skip the large base64 image parts.
    $body = $previews ? strstr($this->requests[0], 'Content-Type: image/jpeg', true) : $this->requests[0];
    expect($this->requests)->toHaveCount(1)
        ->and($recipient->status)->toBe('accepted')
        ->and($recipient->mime_bytes)->toBe(strlen($this->requests[0]))->toBeLessThanOrEqual(8_000_000)
        ->and($recipient->linked_images)->toBe(21 - $previews)
        ->and(substr_count($this->requests[0], 'Content-Type: image/jpeg'))->toBe($previews)
        ->and($recipient->size_fallback->cause ?? null)->toBe($previews === 0 ? 'memory' : null)
        ->and(quoted_printable_decode($body))->toContain('photo-20.jpg', 'photo-21.jpg');
})->with([
    'enough memory for the SES request' => [128, 19],
    'insufficient memory for the SES request' => [48, 0],
]);

it('retries only the recipient explicitly rejected for size and correlates later SES delivery', function (array $refusal): void {
    $this->responses = [null, $refusal];
    $event = ($this->deliver)(['send_to' => "first@example.com\nsecond@example.com"]);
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
    $event = ($this->deliver)();
    $recipient = array_values((array) $event->data->email->recipients)[0];
    expect($this->requests)->toHaveCount(2)
        ->and($event->status)->toBe('error')
        ->and($recipient->reason_code)->toBe('MessageTooLarge')
        ->and($recipient->status)->toBe('rejected')
        ->and($recipient->size_fallback->cause)->toBe('provider')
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
    $event = ($this->deliver)();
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
    $event = ($this->deliver)(['embed_uploaded_images' => $embed]);
    $recipient = array_values((array) $event->data->email->recipients)[0];
    expect($this->requests)->toHaveCount(1)
        ->and($recipient->status)->toBe($status)
        ->and(isset($recipient->size_fallback))->toBeFalse();
})->with([
    'timeout' => [['connection_error' => true, 'message' => 'Connection timed out'], true, 'unknown'],
    'sender identity' => [['code' => 'MessageRejected', 'message' => 'Email address is not verified.'], true, 'rejected'],
    'links only' => [['code' => 'MessageRejected', 'message' => 'Message too large'], false, 'rejected'],
]);

it('distinguishes a missing image from a linked original across recipients and retries', function (): void {
    $missing = 'missing_'.Str::uuid().'.jpg';
    $this->responses = [null, ['code' => 'MessageRejected', 'message' => 'Message too large']];
    $event = ($this->deliver)(['send_to' => "first@example.com\nsecond@example.com"], [
        'photos' => [$missing, $this->photo],
    ]);

    $recipients = collect((array) $event->data->email->recipients)->keyBy('address');
    expect($event->status)->toBe('accepted')
        ->and($this->requests)->toHaveCount(3)
        ->and($recipients['first@example.com']->unavailable_images)->toBe(1)
        ->and($recipients['first@example.com']->linked_images ?? 0)->toBe(0)
        ->and($recipients['second@example.com']->unavailable_images)->toBe(1)
        ->and($recipients['second@example.com']->linked_images)->toBe(1);
    foreach ($this->requests as $message) {
        $decoded = quoted_printable_decode($message);
        expect($decoded)->toContain('photo.jpg', FilenameUrlEncoder::encode($this->photo))
            ->not->toContain(FilenameUrlEncoder::encode($missing))
            ->and(substr_count($decoded, 'missing.jpg (file unavailable)'))->toBe(2);
    }
});

it('does not re-read unusable or over-budget photos for each recipient', function (): void {
    $invalid = 'invalid_'.Str::uuid().'.jpg';
    $missing = 'missing_'.Str::uuid().'.jpg';
    $photos = [$this->photo, $invalid, $missing];
    $notification = new FormEmailNotification(new FormSubmitted($this->form, ['photos' => $photos]), (object) [
        'include_submission_data' => true, 'embed_uploaded_images' => true,
    ]);

    Storage::shouldReceive('exists')->with(FileUploadPathService::getFileUploadPath($this->form->id, $missing))->once()->andReturnFalse();
    foreach ([$this->photo => str_pad($this->jpeg, 200_000, "\0"), $invalid => 'invalid JPEG'] as $name => $contents) {
        $path = FileUploadPathService::getFileUploadPath($this->form->id, $name);
        Storage::shouldReceive('exists')->with($path)->once()->andReturnTrue();
        Storage::shouldReceive('size')->with($path)->once()->andReturn(strlen($contents));
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $contents);
        rewind($stream);
        Storage::shouldReceive('readStream')->with($path)->once()->andReturn($stream);
    }

    foreach (range(1, 3) as $recipient) {
        $attempt = $notification->forRecipient('event', (string) $recipient);
        expect($attempt->size->reserve(5_790_000))->toBeTrue();
        $attempt->toMail(new AnonymousNotifiable());
        expect($attempt->size->linkedImages)->toBe(2)
            ->and($attempt->size->unavailableImages)->toBe(1);
    }
});

it('skips even the file lookup when no more base64 lines fit for this recipient', function (): void {
    $notification = new FormEmailNotification(new FormSubmitted($this->form, ['photos' => [$this->photo]]), (object) [
        'include_submission_data' => true, 'embed_uploaded_images' => true,
    ]);
    $full = $notification->forRecipient('event', 'first');
    expect($full->size->reserve(5_799_351))->toBeTrue()
        ->and($full->size->fits(1))->toBeFalse();

    $storage = Storage::getFacadeRoot();
    Storage::spy();
    $full->toMail(new AnonymousNotifiable());
    Storage::shouldNotHaveReceived('exists');
    Storage::shouldNotHaveReceived('readStream');
    expect($full->size->linkedImages)->toBe(1);

    Storage::swap($storage);
    $other = $notification->forRecipient('event', 'second');
    $other->toMail(new AnonymousNotifiable());
    expect($other->size->linkedImages)->toBe(0);
});

it('bounds preview work across recipients when only one base64 line fits', function (int $bytes, int $reads): void {
    $photos = array_map(fn ($n): string => 'photo-'.$n.'_'.Str::uuid().'.jpg', range(1, 100));
    $notification = new FormEmailNotification(new FormSubmitted($this->form, ['photos' => $photos]), (object) [
        'include_submission_data' => true, 'embed_uploaded_images' => true,
    ]);

    Storage::shouldReceive('exists')->times($reads)->andReturnTrue();
    Storage::shouldReceive('size')->times($reads)->andReturn($bytes);
    Storage::shouldReceive('readStream')->times($reads)->andReturnUsing(function () use ($bytes): mixed {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $this->jpeg);
        ftruncate($stream, $bytes);
        rewind($stream);
        return $stream;
    });

    withEmailMemoryHeadroom(128, function () use ($notification): void {
        foreach (['first', 'second'] as $id) {
            $attempt = $notification->forRecipient('event', $id);
            expect($attempt->size->reserve(5_799_351 - 57))->toBeTrue()
                ->and($attempt->size->fits(1))->toBeTrue()
                ->and($attempt->size->fits(58))->toBeFalse();
            $mail = $attempt->toMail(new AnonymousNotifiable());
            expect($attempt->size->linkedImages)->toBe(100)
                ->and((string) $mail->render())->toContain('photo-1.jpg', 'photo-100.jpg')->not->toContain('src="cid:');
        }
    });
})->with([
    'file count' => [10_000, 32],
    'total source bytes' => [16 * 1024 * 1024, 4],
]);

it('reuses previews for every recipient after reaching the source limit', function (): void {
    $photos = [];
    foreach (range(1, 100) as $index) {
        $name = 'photo-'.$index.'_'.Str::uuid().'.jpg';
        Storage::put(FileUploadPathService::getFileUploadPath($this->form->id, $name), $this->jpeg);
        $photos[] = $name;
    }

    $event = withEmailMemoryHeadroom(64, fn (): \App\Models\Integration\FormIntegrationsEvent => ($this->deliver)([
        'send_to' => "first@example.com\nsecond@example.com",
    ], ['photos' => $photos]));

    expect($event->status)->toBe('accepted')->and($this->requests)->toHaveCount(2);
    foreach (array_values((array) $event->data->email->recipients) as $index => $recipient) {
        expect($recipient->linked_images)->toBe(68)
            ->and(substr_count($this->requests[$index], 'Content-Type: image/jpeg'))->toBe(32)
            ->and(quoted_printable_decode($this->requests[$index]))->toContain('photo-100.jpg');
    }
});

it('leaves a large photo on storage if there is too little memory to read it', function (): void {
    $path = FileUploadPathService::getFileUploadPath($this->form->id, $this->photo);
    Storage::shouldReceive('exists')->with($path)->once()->andReturnTrue();
    Storage::shouldReceive('size')->with($path)->once()->andReturn(16 * 1024 * 1024);
    Storage::shouldNotReceive('readStream', 'get');

    $event = withEmailMemoryHeadroom(20, $this->deliver);
    $recipient = array_values((array) $event->data->email->recipients)[0];
    expect($recipient->status)->toBe('accepted')->and($recipient->linked_images)->toBe(1)
        ->and(quoted_printable_decode($this->requests[0]))->toContain('photo.jpg', 'signature=');
});

it('drops previews before a PDF that fits the final message on its own', function (bool $rejected): void {
    $submission = $this->form->submissions()->create(['data' => []]);
    $template = emailPdfTemplate($this->form, 'photos');
    Storage::put('tmp/large.pdf', str_repeat('p', 5_400_000));
    Storage::put(FileUploadPathService::getFileUploadPath($this->form->id, $this->photo), str_pad($this->jpeg, 300_000, "\0"));
    $this->mock(PdfCacheService::class)->shouldReceive('getOrGenerateFromTemplate')->once()->andReturn('tmp/large.pdf');
    if ($rejected) {
        $this->responses = [['code' => 'MessageRejected', 'message' => 'Message too large']];
    }

    $event = withEmailMemoryHeadroom(128, fn (): \App\Models\Integration\FormIntegrationsEvent => ($this->deliver)([
        'pdf_template_ids' => [$template->id],
        'email_content' => str_repeat('body ', 36_000),
    ], ['submission_id' => $submission->id]));

    $recipient = array_values((array) $event->data->email->recipients)[0];
    expect($recipient->status)->toBe('accepted')
        ->and($this->requests)->toHaveCount($rejected ? 2 : 1)
        ->and(strlen($this->requests[0]))->toBeLessThanOrEqual(8_000_000)
        ->and(substr_count($this->requests[0], 'Content-Type: application/pdf'))->toBe(1)
        ->and(substr_count($this->requests[0], 'Content-Type: image/jpeg'))->toBe(0)
        ->and(quoted_printable_decode(strstr($this->requests[0], 'Content-Type: application/pdf', true)))
        ->toContain('photo.jpg')->not->toContain('cid:', '/pdf-templates/')
        ->and($recipient->linked_images)->toBe(1)
        ->and($recipient->linked_pdfs ?? 0)->toBe((int) $rejected)
        ->and($recipient->mime_bytes)->toBe(strlen($this->requests[(int) $rejected]))
        ->and($recipient->size_fallback->cause)->toBe($rejected ? 'provider' : 'budget');
    if ($rejected) {
        expect($recipient->size_fallback->original_bytes)->toBe(strlen($this->requests[0]))
            ->and(quoted_printable_decode($this->requests[1]))->toContain('/pdf-templates/', 'photo.jpg')
            ->not->toContain('Content-Type: application/pdf');
    } else {
        expect($recipient->size_fallback->original_bytes)->toBeGreaterThan(8_000_000)
            ->and(Storage::disk('local-notifications')->files('email-pdfs'))->toBeEmpty();
    }
})->with(['accepted PDF' => [false], 'provider requires links' => [true]]);

it('replaces the PDF and previews before contacting SES', function (int $headroom, string $cause): void {
    $submission = $this->form->submissions()->create(['data' => []]);
    $template = PdfTemplate::create([
        'form_id' => $this->form->id, 'name' => 'Report', 'filename' => 'report.pdf', 'original_filename' => 'report.pdf',
        'file_path' => 'pdf-templates/report.pdf', 'file_size' => 5_700_000, 'page_count' => 1,
    ]);
    Storage::put('tmp/report.pdf', str_repeat('p', 5_700_000));
    $cache = $this->mock(PdfCacheService::class);
    $cache->shouldReceive('getOrGenerateFromTemplate')->once()->andReturn('tmp/report.pdf');
    $event = withEmailMemoryHeadroom($headroom, fn (): \App\Models\Integration\FormIntegrationsEvent => ($this->deliver)([
        'pdf_template_ids' => [$template->id],
        'email_content' => 'Start of message '.str_repeat('body ', 50_000).'end of message',
    ], ['submission_id' => $submission->id]));

    $recipient = array_values((array) $event->data->email->recipients)[0];
    expect($this->requests)->toHaveCount(1)
        ->and($recipient->size_fallback->cause)->toBe($cause)
        ->and($recipient->mime_bytes)->toBe(strlen($this->requests[0]))->toBeLessThanOrEqual(8_000_000)
        ->and($recipient->linked_pdfs)->toBe(1)
        ->and($recipient->linked_images)->toBe(1);
    if ($cause === 'memory') {
        expect($recipient->size_fallback->original_bytes)->toBeNull();
    } else {
        expect($recipient->size_fallback->original_bytes)->toBeGreaterThan(8_000_000);
    }
    $decoded = html_entity_decode(quoted_printable_decode($this->requests[0]));
    expect($decoded)->toContain('Start of message', 'end of message', 'photo.jpg', '/pdf-templates/')
        ->not->toContain('Content-Type: application/pdf', 'Content-Type: image/jpeg', 'cid:');
    $plain = strstr(quoted_printable_decode($this->requests[0]), 'Content-Type: text/html', true);
    expect($plain)->toContain('photo.jpg', '/submissions/file', '/pdf-templates/', '&signature=');
    preg_match('/href="([^"]+\/pdf-templates\/[^"]+)"/', $decoded, $matches);
    $this->actingAsGuest();
    $pdf = $this->get($matches[1])->assertOk()->assertHeader('content-type', 'application/pdf');
    expect(strlen($pdf->streamedContent()))->toBe(5_700_000);
    $this->travel(25)->hours();
    $this->get($matches[1])->assertForbidden();
    NotificationPdfStore::pruneExpired();
    expect(Storage::disk('local-notifications')->files('email-pdfs'))->toBeEmpty();
    Storage::assertExists('tmp/report.pdf');
})->with([
    'exact MIME measurement exceeds the budget' => [128, 'budget'],
    'insufficient memory for MIME encoding' => [32, 'memory'],
]);

it('records a missing PDF while delivering the rest of the notification', function (string $missing): void {
    $submission = $this->form->submissions()->create(['data' => []]);
    $template = PdfTemplate::create([
        'form_id' => $this->form->id, 'name' => 'Report', 'filename' => 'report.pdf', 'original_filename' => 'report.pdf',
        'file_path' => 'pdf-templates/report.pdf', 'file_size' => 100, 'page_count' => 1,
    ]);
    $cache = $this->mock(PdfCacheService::class);
    if ($missing === 'template') {
        $template->delete();
    }
    if ($missing === 'file') {
        $cache->shouldReceive('getOrGenerateFromTemplate')->once()->andReturn('tmp/missing.pdf');
    } else {
        $cache->shouldNotReceive('getOrGenerateFromTemplate');
    }
    $event = ($this->deliver)(['pdf_template_ids' => [$template->id]], $missing === 'submission' ? [] : ['submission_id' => $submission->id]);

    $recipient = array_values((array) $event->data->email->recipients)[0];
    expect($recipient->status)->toBe('accepted')
        ->and($recipient->unavailable_pdfs)->toBe(1)
        ->and($this->requests)->toHaveCount(1)
        ->and($this->requests[0])->not->toContain('/pdf-templates/');
})->with(['file', 'template', 'submission']);

it('skips a queued notification for a submission that was deleted before delivery', function (): void {
    $submission = $this->form->submissions()->create(['data' => ['photos' => [$this->photo]]]);
    $submission->deleteQuietly();
    $this->mock(PdfCacheService::class)->shouldNotReceive('getOrGenerateFromTemplate');
    Storage::shouldReceive('readStream')->never();

    $event = ($this->deliver)(['pdf_template_ids' => [1]], ['submission_id' => $submission->id]);

    expect($event->status)->toBe('skipped')
        ->and($event->data->email->reason)->toContain('submission no longer exists')
        ->and((array) $event->data->email->recipients)->toBeEmpty()
        ->and($this->requests)->toBeEmpty();
});

it('declines PDF generation before opening an image too large for the worker', function (): void {
    $path = FileUploadPathService::getFileUploadPath($this->form->id, $this->photo);
    Storage::shouldReceive('exists')->with($path)->once()->andReturnTrue();
    Storage::shouldReceive('size')->with($path)->once()->andReturn(16 * 1024 * 1024);
    Storage::shouldNotReceive('readStream', 'get');

    $resolve = fn (): ?string => (new PdfImageResolver($this->form))->resolveContent($this->photo);
    expect(fn (): ?string => withEmailMemoryHeadroom(20, $resolve))->toThrow(PdfNotSupportedException::class);
});

it('reclaims a previous message before declining a small PDF image', function (): void {
    $resolver = new PdfImageResolver($this->form);
    $content = withEmailMemoryHeadroom(20, function () use ($resolver): ?string {
        $previous = new stdClass();
        $previous->view = $previous;
        $previous->body = str_repeat('x', 14 * 1024 * 1024);
        unset($previous);

        return $resolver->resolveContent($this->photo);
    });

    expect($content)->toBe($this->jpeg);
});

it('budgets a rebuilt PDF template by the actual bytes even with stale size metadata', function (): void {
    $template = emailPdfTemplate($this->form, 'photos');
    $template->updateQuietly(['file_size' => 5 * 1024 * 1024]);
    $submission = $this->form->submissions()->create(['data' => []]);
    $path = withEmailMemoryHeadroom(12, fn (): string => app(PdfGeneratorService::class)
        ->generateFromTemplate($this->form, $submission, $template));
    expect(Storage::get($path))->toStartWith('%PDF');
});

it('never caches a partial PDF when a known image cannot be read', function (string $failure): void {
    Exceptions::fake();
    $template = emailPdfTemplate($this->form, 'photos');
    $submission = $this->form->submissions()->create(['data' => ['photos' => [$this->photo]]]);
    $path = FileUploadPathService::getFileUploadPath($this->form->id, $this->photo);
    $disk = Storage::disk();
    Storage::shouldReceive('readStream')->with($template->file_path)->once()->andReturn($disk->readStream($template->file_path));
    if ($failure === 'exists') {
        Storage::shouldReceive('exists')->with($path)->once()->andThrow(UnableToCheckFileExistence::forLocation($path));
        Storage::shouldReceive('exists')->with('assets/forms/'.$this->photo)->once()->andReturnFalse();
    } else {
        Storage::shouldReceive('exists')->with($path)->once()->andReturnTrue();
        if ($failure === 'size') {
            Storage::shouldReceive('size')->with($path)->once()->andThrow(UnableToRetrieveMetadata::fileSize($path));
        } else {
            Storage::shouldReceive('size')->with($path)->once()->andReturn(strlen($this->jpeg));
            Storage::shouldReceive('readStream')->with($path)->once()->andThrow(UnableToReadFile::fromLocation($path));
        }
    }
    Storage::shouldReceive('put')->never();

    $event = ($this->deliver)(['pdf_template_ids' => [$template->id], 'embed_uploaded_images' => false], [
        'submission_id' => $submission->id,
    ]);

    Exceptions::assertReported(PdfNotSupportedException::class);
    $recipient = array_values((array) $event->data->email->recipients)[0];
    expect($recipient->status)->toBe('accepted')
        ->and($recipient->unavailable_pdfs)->toBe(1)
        ->and($this->requests)->toHaveCount(1)
        ->and(quoted_printable_decode($this->requests[0]))->toContain('photo.jpg')
        ->not->toContain('Content-Type: application/pdf', '/pdf-templates/');
})->with(['exists', 'size', 'stream']);

it('sends the notification even when an image is too large to generate its PDF', function (string $ext, int $width, int $height, int $headroom, bool $fits): void {
    $photo = 'photo_'.Str::uuid().'.'.$ext;
    withEmailMemoryHeadroom(64, function () use ($ext, $width, $height, $photo): void {
        ob_start();
        if ($ext === 'gif') {
            $image = imagecreate($width, $height);
            imagecolorallocate($image, 20, 40, 60);
            imagegif($image);
        } else {
            $image = imagecreatetruecolor($width, $height);
            imagesavealpha($image, true);
            imagepng($image);
        }
        Storage::put(FileUploadPathService::getFileUploadPath($this->form->id, $photo), ob_get_clean());
    });

    $template = emailPdfTemplate($this->form, 'photos');
    $submission = $this->form->submissions()->create(['data' => ['photos' => [$photo]]]);
    $event = withEmailMemoryHeadroom($headroom, fn (): \App\Models\Integration\FormIntegrationsEvent => ($this->deliver)([
        'pdf_template_ids' => [$template->id],
    ], ['submission_id' => $submission->id, 'photos' => [$photo]]));

    $recipient = array_values((array) $event->data->email->recipients)[0];
    $generated = Storage::files('tmp/pdf-output');
    expect($recipient->status)->toBe('accepted')
        ->and($recipient->unavailable_pdfs ?? 0)->toBe($fits ? 0 : 1)
        ->and($this->requests)->toHaveCount(1)
        ->and(quoted_printable_decode($this->requests[0]))->toContain('photo.'.$ext, 'signature=')
        ->and(substr_count($this->requests[0], 'Content-Type: application/pdf'))->toBe((int) $fits)
        ->and($generated)->toHaveCount((int) $fits);
    if ($fits) {
        expect(Storage::get($generated[0]))->toContain('/Width '.$width, '/Height '.$height, $ext === 'gif' ? '/Indexed' : '/SMask');
    }
})->with([
    'small transparent PNG' => ['png', 200, 150, 24, true],
    'large transparent PNG' => ['png', 2400, 1800, 24, false],
    'large indexed GIF' => ['gif', 4096, 3072, 128, true],
    'too little memory to convert a GIF' => ['gif', 4096, 3072, 24, false],
]);

it('uses the queued answers for both the attached and linked PDF after a submission edit', function (): void {
    $this->form->update(['properties' => [
        ['id' => 'contact', 'name' => 'Contact', 'type' => 'email'],
        ['id' => 'answer', 'name' => 'Answer', 'type' => 'text'],
    ]]);
    $template = emailPdfTemplate($this->form, 'answer');
    $submission = $this->form->submissions()->create(['data' => ['contact' => 'first@example.com', 'answer' => 'OriginalAnswer']]);
    $queued = $submission->data + ['submission_id' => $submission->id];
    $submission->updateQuietly(['data' => ['contact' => 'later@example.com', 'answer' => 'RevisedAnswer']]);

    $this->responses = [['code' => 'MessageRejected', 'message' => 'Message too large']];
    $event = ($this->deliver)([
        'send_to' => '<span mention="true" mention-field-id="contact">Contact</span>',
        'pdf_template_ids' => [$template->id],
    ], $queued);

    expect($event->status)->toBe('accepted')->and($this->requests)->toHaveCount(2);
    $decoded = html_entity_decode(quoted_printable_decode($this->requests[1]));
    expect($decoded)->toContain('To: first@example.com', 'OriginalAnswer')
        ->not->toContain('later@example.com', 'RevisedAnswer');
    preg_match('/href="([^"]+\/pdf-templates\/[^"]+)"/', $decoded, $matches);

    $generated = Storage::files('tmp/pdf-output');
    expect($generated)->toHaveCount(1);
    $this->travel(2)->hours();
    $this->artisan('schedule:test', ['--name' => 'prune-pdf-cache'])->assertSuccessful();
    Storage::assertMissing($generated[0]);

    $this->actingAsGuest();
    $pdf = $this->get($matches[1])->assertOk()->streamedContent();
    expect(str_replace("\r\n", '', $this->requests[0]))->toContain(base64_encode($pdf));
    $reader = new PdfReader(new PdfParser(StreamReader::createByString($pdf)));
    expect($reader->getPage(1)->getContentStream())->toContain('OriginalAnswer')->not->toContain('RevisedAnswer');
    expect($submission->fresh()->data['answer'])->toBe('RevisedAnswer');
});

it('keeps colliding PDF names distinct on attachments, in both email bodies and on download', function (): void {
    $this->form->update(['title' => 'Application']);
    $submission = $this->form->submissions()->create(['data' => []]);
    $ids = [];
    $cache = $this->mock(PdfCacheService::class);
    foreach (['Payment', 'Insurance', 'Approval'] as $name) {
        $template = emailPdfTemplate($this->form, 'photos');
        $template->update(['name' => $name]);
        $ids[] = $template->id;
        Storage::put("tmp/$name.pdf", "%PDF-1.4 $name");
        $cache->shouldReceive('getOrGenerateFromTemplate')->once()->ordered()->andReturn("tmp/$name.pdf");
    }
    $this->responses = [['code' => 'MessageRejected', 'message' => 'Message too large']];
    $event = ($this->deliver)(['pdf_template_ids' => $ids, 'include_submission_data' => false], [
        'submission_id' => $submission->id,
    ]);
    expect($event->status)->toBe('accepted')->and($this->requests)->toHaveCount(2);
    $decoded = html_entity_decode(quoted_printable_decode($this->requests[1]));
    expect($decoded)->not->toContain('Payment', 'Insurance', 'Approval');
    preg_match_all('/href="([^"]+\/pdf-templates\/[^"]+)"/', $decoded, $matches);
    expect($matches[1])->toHaveCount(3);
    foreach (['Payment', 'Insurance', 'Approval'] as $index => $content) {
        $suffix = $index === 0 ? '' : '-'.($index + 1);
        $filename = "application-{$submission->id}{$suffix}.pdf";
        expect($this->requests[0])->toContain($filename)
            ->and(substr_count($decoded, "Download $filename"))->toBe(2);
        expect($this->get($matches[1][$index])->assertOk()->assertDownload($filename)->streamedContent())->toBe("%PDF-1.4 $content");
    }
});

it('keeps worker PDFs readable by PHP-FPM outside the served local disk', function (): void {
    Storage::fake('local', ['visibility' => 'public', 'directory_visibility' => 'public', 'serve' => true]);
    $submission = $this->form->submissions()->create(['data' => []]);
    $template = emailPdfTemplate($this->form, 'photos');
    $source = app(PdfGeneratorService::class)->generateFromTemplate($this->form, $submission, $template);
    $url = NotificationPdfStore::createLink($submission, $template, $source, 'report.pdf');

    $disk = Storage::disk('local-notifications');
    $snapshot = collect($disk->files('email-pdfs'))->sole();
    Storage::assertMissing($snapshot);
    expect($disk->getVisibility($snapshot))->toBe('private')
        ->and(fileperms($disk->path($snapshot)) & 0777)->toBe(0640)
        ->and(config('filesystems.disks.local-notifications.serve', false))->toBeFalse();
    $this->actingAsGuest();
    expect($this->get($url)->assertOk()->streamedContent())->toBe(Storage::get($source));
});

it('limits the fallback link to the original PDF without sharing edit access or later revisions', function (): void {
    $this->form->update(['editable_submissions' => true]);
    $submission = $this->form->submissions()->create(['data' => [], 'public_id' => (string) Str::uuid()]);
    $template = PdfTemplate::create([
        'form_id' => $this->form->id, 'name' => 'Original', 'filename' => 'original.pdf', 'original_filename' => 'original.pdf',
        'filename_pattern' => 'original', 'file_path' => 'pdf-templates/original.pdf', 'file_size' => 100, 'page_count' => 1,
    ]);
    Storage::put('tmp/original.pdf', '%PDF-1.4 original');
    $this->mock(PdfCacheService::class)->shouldReceive('getOrGenerateFromTemplate')->once()->andReturn('tmp/original.pdf');
    $this->responses = [['code' => 'MessageRejected', 'message' => 'Message too large']];
    $event = ($this->deliver)([
        'pdf_template_ids' => [$template->id], 'link_edit_submission' => false, 'include_submission_data' => false,
    ], ['submission_id' => $submission->id]);

    expect($event->status)->toBe('accepted')->and($this->requests)->toHaveCount(2)
        ->and($this->requests[0])->toContain('Content-Type: application/pdf');
    $decoded = html_entity_decode(quoted_printable_decode($this->requests[1]));
    expect($decoded)->not->toContain($submission->public_id, 'Content-Type: application/pdf', 'photo.jpg');
    preg_match('/href="([^"]+\/pdf-templates\/[^"]+)"/', $decoded, $matches);
    $url = $matches[1];
    expect($url)->toContain('/email/', 'signature=');
    $disk = Storage::disk('local-notifications');
    expect($disk->getVisibility(collect($disk->files('email-pdfs'))->sole()))->toBe('private');

    $submission->updateQuietly(['data' => ['new' => 'A later revision']]);
    $template->update(['filename_pattern' => 'revised', 'zone_mappings' => [['field_id' => 'new']]]);
    Storage::delete('tmp/original.pdf');
    $this->actingAsGuest();
    $this->travel(2)->hours();
    NotificationPdfStore::pruneExpired();
    $this->get($url.'&extra=value')->assertForbidden();
    $download = $this->get($url)->assertOk()->assertDownload('original.pdf');
    expect($download->streamedContent())->toBe('%PDF-1.4 original');

    $event->integration->updateQuietly(['data' => ['pdf_template_ids' => []]]);
    expect($template->isInUse())->toBeFalse();
    $template->delete();
    expect($this->get($url)->assertOk()->streamedContent())->toBe('%PDF-1.4 original');
    $this->form->deleteQuietly();
    $this->get($url)->assertNotFound();
    $this->form->restoreQuietly();
    $submission->deleteQuietly();
    $this->get($url)->assertNotFound();
});

it('prunes other expired PDFs if one deletion fails and retries the remaining file on the next run', function (): void {
    Exceptions::fake();
    $snapshot = fn (int $offset): string => 'email-pdfs/'.now()->addHours($offset)->timestamp.'-'.Str::uuid().'.pdf';
    $first = $snapshot(-2);
    $second = $snapshot(-1);
    $live = $snapshot(1);
    $driver = Mockery::mock(FilesystemOperator::class);
    $disk = Mockery::mock(FilesystemAdapter::class);
    Storage::shouldReceive('disk')->twice()->andReturn($disk);
    $disk->shouldReceive('getDriver')->twice()->andReturn($driver);
    $driver->shouldReceive('listContents')->with('email-pdfs')->twice()->andReturn(
        new DirectoryListing([new FileAttributes($first), new FileAttributes($second), new FileAttributes($live)]),
        new DirectoryListing([new FileAttributes($first), new FileAttributes($live)]),
    );
    $driver->shouldReceive('delete')->with($first)->once()->ordered()->andThrow(UnableToDeleteFile::atLocation($first));
    $driver->shouldReceive('delete')->with($second)->once()->ordered();
    $driver->shouldReceive('delete')->with($first)->once()->ordered();

    NotificationPdfStore::pruneExpired();
    Exceptions::assertReported(UnableToDeleteFile::class);
    NotificationPdfStore::pruneExpired();
});

it('delivers an editor image over the attachment budget within the SES limit', function (bool $includeUpload): void {
    withEmailMemoryHeadroom(144, function () use ($includeUpload): void {
        // Rich text editor images live in the HTML, independently of uploaded files.
        $image = base64_encode(str_pad($this->jpeg, 6_161_676, "\0"));
        $event = ($this->deliver)([
            'send_to' => "first@example.com\nsecond@example.com",
            'email_content' => '<p>Before</p><img src="data:image/jpeg;base64,'.$image.'"><p>After</p>',
            'include_submission_data' => $includeUpload,
            'embed_uploaded_images' => $includeUpload,
        ]);

        expect($event->status)->toBe('accepted')
            ->and($this->requests)->toHaveCount(2);
        foreach (array_values((array) $event->data->email->recipients) as $index => $recipient) {
            expect($recipient->mime_bytes)->toBe(strlen($this->requests[$index]))
                ->toBeGreaterThan(8_000_000)->toBeLessThan(10 * 1024 * 1024)
                ->and($recipient->size_fallback->cause ?? null)->toBe($includeUpload ? 'budget' : null)
                ->and($recipient->linked_images ?? 0)->toBe((int) $includeUpload);
            $decoded = quoted_printable_decode($this->requests[$index]);
            $text = strstr($decoded, 'Content-Type: text/html', true);
            expect($text)->toContain('Before', 'After')->not->toContain('data:image/jpeg');
            expect($decoded)->toContain('To: '.$recipient->address, 'Before', 'data:image/jpeg;base64,'.$image, 'After')
                ->not->toContain('cid:');
            expect(str_contains($decoded, 'photo.jpg'))->toBe($includeUpload);
        }
    });
})->with(['editor image only' => false, 'after linking an uploaded photo' => true]);

it('keeps enough memory to render both email bodies and send to the next SMTP recipient', function (int $uploads, int $headroom, string $cause, string $attributes): void {
    // Consume the MIME stream without retaining a copy of each recipient's email.
    $smtp = new class () extends SmtpTransport {
        public array $sizes = [];

        protected function doSend(SentMessage $message): void
        {
            $bytes = 0;
            foreach ($message->toIterable() as $chunk) {
                $bytes += strlen($chunk);
            }
            $this->sizes[] = $bytes;
        }
    };
    config(['mail.default' => 'smtp']);
    Mail::extend('smtp', fn (): SmtpTransport => $smtp);
    Mail::purge('smtp');

    withEmailMemoryHeadroom(144, function () use ($smtp, $uploads, $headroom, $cause, $attributes): void {
        // The editor HTML fits below 8 MB, but the complete MIME message will not.
        // Eight full-size photos must stay on disk when Blade needs this memory.
        $photos = [$this->photo];
        if ($cause === 'memory') {
            $photos = array_map(fn (int $index): string => 'photo-'.$index.'_'.Str::uuid().'.jpg', range(1, $uploads));
            Storage::shouldReceive('exists', 'readStream', 'get')->never();
        }
        $handler = ($this->prepareDelivery)([
            'send_to' => "first@example.com\nsecond@example.com",
            'email_content' => '<p>Before</p><img'.$attributes.' src="data:image/jpeg;base64,'.base64_encode(str_pad($this->jpeg, 5_859_043, "\0")).'"><p>After</p>',
        ], ['photos' => $photos]);
        $event = withEmailMemoryHeadroom($headroom, $handler->run(...));
        expect($event->status)->toBe('accepted')
            ->and($smtp->sizes)->toHaveCount(2);
        foreach (array_values((array) $event->data->email->recipients) as $index => $recipient) {
            expect($recipient->mime_bytes)->toBe($smtp->sizes[$index])->toBeGreaterThan(8_000_000)
                ->and($recipient->size_fallback->cause)->toBe($cause)
                ->and($recipient->linked_images)->toBe($uploads);
            if ($cause === 'memory') {
                expect($recipient->size_fallback->original_bytes)->toBeNull();
            } else {
                expect($recipient->size_fallback->original_bytes)->toBeGreaterThan($recipient->mime_bytes);
            }
        }
    });
})->with([
    'skip loading photos before rendering' => [8, 64, 'memory', ''],
    'convert Quill image alignment without duplicating the image' => [8, 50, 'memory', ' class="ql-resize-style-center" style="max-width:100%;"'],
    'release the first render before rebuilding with links' => [1, 96, 'budget', ''],
]);

it('records a memory refusal when the editor image alone would exhaust the worker during rendering', function (): void {
    withEmailMemoryHeadroom(144, function (): void {
        $handler = ($this->prepareDelivery)([
            'send_to' => "first@example.com\nsecond@example.com",
            'email_content' => '<img src="data:image/jpeg;base64,'.base64_encode(str_pad($this->jpeg, 5_859_043, "\0")).'">',
        ]);
        $event = withEmailMemoryHeadroom(32, $handler->run(...));
        expect($event->status)->toBe('error')
            ->and($this->requests)->toBeEmpty()
            ->and((array) $event->data->email->recipients)->toHaveCount(2);
        foreach ($event->data->email->recipients as $recipient) {
            expect($recipient->status)->toBe('blocked')
                ->and($recipient->reason)->toContain('memory')
                ->and($recipient->size_fallback ?? null)->toBeNull();
        }
    });
});

it('checks available memory before serializing a large template for SES', function (int $headroom, string $status): void {
    // Stub only HTTP so the SDK still builds and signs the actual request body.
    $ses = new SesClient($this->sesConfig + [
        'http_handler' => function ($request): \GuzzleHttp\Promise\PromiseInterface {
            $this->requests[] = $request->getBody()->getSize();
            return Create::promiseFor(new Response(
                200,
                ['Content-Type' => 'text/xml'],
                '<SendRawEmailResponse><SendRawEmailResult><MessageId>sent-id</MessageId></SendRawEmailResult></SendRawEmailResponse>'
            ));
        },
    ]);
    Mail::extend('ses', fn (): SesTransport => new SesTransport($ses));
    Mail::purge('ses');

    withEmailMemoryHeadroom(144, function () use ($headroom, $status): void {
        $handler = ($this->prepareDelivery)([
            'email_content' => '<p>Before</p><img src="data:image/jpeg;base64,'.base64_encode(str_pad($this->jpeg, 6_161_676, "\0")).'"><p>After</p>',
            'include_submission_data' => false,
            'embed_uploaded_images' => false,
        ]);
        $event = withEmailMemoryHeadroom($headroom, $handler->run(...));
        $recipient = array_values((array) $event->data->email->recipients)[0];
        expect($recipient->status)->toBe($status)
            ->and($recipient->mime_bytes)->toBeGreaterThan(8_000_000);
        if ($status === 'accepted') {
            expect($this->requests)->toHaveCount(1)
                ->and($this->requests[0])->toBeGreaterThan($recipient->mime_bytes);
        } else {
            expect($this->requests)->toBeEmpty()
                ->and($recipient->reason)->toContain('memory');
        }
    });
})->with([
    'enough room to serialize the request' => [80, 'accepted'],
    'insufficient memory even without attachments' => [64, 'blocked'],
]);

it('records a clear local failure without contacting SES when the body alone exceeds the SES limit', function (): void {
    $event = withEmailMemoryHeadroom(128, fn (): \App\Models\Integration\FormIntegrationsEvent => ($this->deliver)([
        // Both text and HTML escape "=" as "=3D" under quoted-printable encoding.
        'email_content' => str_repeat('== ', 800_000),
        'embed_uploaded_images' => false,
    ]));

    $recipient = array_values((array) $event->data->email->recipients)[0];
    expect($this->requests)->toBeEmpty()
        ->and($event->status)->toBe('error')
        ->and($recipient->status)->toBe('blocked')
        ->and($recipient->reason_code)->toBe('EmailSizeLimitExceeded')
        ->and($recipient->reason)->toContain('SES')
        ->and($recipient->mime_bytes)->toBeGreaterThan(10 * 1024 * 1024);
});
