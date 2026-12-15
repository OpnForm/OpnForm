<?php

use App\Models\Integration\FormIntegrationsEvent;
use Aws\Ses\SesClient;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Illuminate\Mail\Transport\SesTransport;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Tests\TestHelpers\MemoryHeadroom;
use Tests\TestHelpers\SendsFormEmails;

uses(SendsFormEmails::class);

it('delivers an editor image over the attachment budget within the SES limit', function (bool $includeUpload): void {
    MemoryHeadroom::with(144, function () use ($includeUpload): void {
        // Rich text editor images live in the HTML, independently of uploaded files.
        $image = base64_encode(str_pad($this->jpeg, 6_161_676, "\0"));
        $event = $this->deliver([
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

    MemoryHeadroom::with(144, function () use ($smtp, $uploads, $headroom, $cause, $attributes): void {
        // The editor HTML fits below 8 MB, but the complete MIME message will not.
        // Eight full-size photos must stay on disk when Blade needs this memory.
        $photos = [$this->photo];
        if ($cause === 'memory') {
            $photos = array_map(fn (int $index): string => 'photo-'.$index.'_'.Str::uuid().'.jpg', range(1, $uploads));
            Storage::shouldReceive('exists', 'readStream', 'get')->never();
        }
        $handler = $this->prepareDelivery([
            'send_to' => "first@example.com\nsecond@example.com",
            'email_content' => '<p>Before</p><img'.$attributes.' src="data:image/jpeg;base64,'.base64_encode(str_pad($this->jpeg, 5_859_043, "\0")).'"><p>After</p>',
        ], ['photos' => $photos]);
        $event = MemoryHeadroom::with($headroom, $handler->run(...));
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
    MemoryHeadroom::with(144, function (): void {
        $handler = $this->prepareDelivery([
            'send_to' => "first@example.com\nsecond@example.com",
            'email_content' => '<img src="data:image/jpeg;base64,'.base64_encode(str_pad($this->jpeg, 5_859_043, "\0")).'">',
        ]);
        $event = MemoryHeadroom::with(32, $handler->run(...));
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

    MemoryHeadroom::with(144, function () use ($headroom, $status): void {
        $handler = $this->prepareDelivery([
            'email_content' => '<p>Before</p><img src="data:image/jpeg;base64,'.base64_encode(str_pad($this->jpeg, 6_161_676, "\0")).'"><p>After</p>',
            'include_submission_data' => false,
            'embed_uploaded_images' => false,
        ]);
        $event = MemoryHeadroom::with($headroom, $handler->run(...));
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
    $event = MemoryHeadroom::with(128, fn (): FormIntegrationsEvent => $this->deliver([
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
