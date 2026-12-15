<?php

use App\Events\Forms\FormSubmitted;
use App\Models\Integration\FormIntegrationsEvent;
use App\Notifications\Forms\FormEmailNotification;
use App\Service\Storage\FilenameUrlEncoder;
use App\Service\Storage\FileUploadPathService;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestHelpers\MemoryHeadroom;
use Tests\TestHelpers\SendsFormEmails;

uses(SendsFormEmails::class);

it('sends two 6 MiB photos as previews with signed originals in a single small MIME message', function (): void {
    $photos = [$this->photo, 'another_'.Str::uuid().'.jpg'];
    foreach ($photos as $photo) {
        Storage::put(FileUploadPathService::getFileUploadPath($this->form->id, $photo), str_pad($this->jpeg, 6 * 1024 * 1024, "\0"));
    }

    $event = $this->deliver([], ['photos' => $photos]);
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

it('embeds multiple uploaded images and signatures vertically', function (): void {
    $this->form->update(['properties' => [
        ['id' => 'images', 'name' => 'Images', 'type' => 'files'],
        ['id' => 'signature', 'name' => 'Signature', 'type' => 'signature'],
    ]]);
    $message = $this->deliveredMessage([], [
        'images' => [$this->uploadPng('company-logo')],
        'signature' => $this->uploadPng('sign', 6 * 1024 * 1024),
    ]);
    $html = html_entity_decode($message->getHtmlBody());

    expect(substr_count($html, 'src="cid:'))->toBe(2)
        ->and($html)->toContain('company-logo.png')
        ->and($html)->toContain('sign.png')
        ->and(strpos($html, 'company-logo.png'))->toBeLessThan(strpos($html, 'sign.png'))
        ->and($message->getAttachments())->toHaveCount(2);

    foreach ($message->getAttachments() as $attachment) {
        expect($attachment->getDisposition())->toBe('inline')
            ->and($attachment->getContentType())->toBe('image/png')
            ->and(strlen($attachment->getBody()))->toBeLessThanOrEqual(300_000)
            ->and($attachment->getContentId())->toEndWith('@opnform')
            ->and($html)->toContain('cid:' . $attachment->getContentId());
    }
});

it('falls back to a readable link for each image that is too large', function (): void {
    $message = $this->deliveredMessage([], [
        'photos' => [$this->uploadPng('small-image'), $this->uploadPng('large-image', 16 * 1024 * 1024 + 1)],
    ]);
    $html = html_entity_decode($message->getHtmlBody());

    expect(substr_count($html, 'src="cid:'))->toBe(1)
        ->and($html)->toContain('🖼️ small-image.png')
        ->and($html)->toContain('🖼️ large-image.png')
        ->and($message->getAttachments())->toHaveCount(1);
});

it('shares a MIME part across fields without sharing the first recipient fallback', function (): void {
    $this->form->update(['properties' => [
        ['id' => 'photos', 'name' => 'Photos', 'type' => 'files'],
        ['id' => 'copy', 'name' => 'Copy', 'type' => 'files'],
    ]]);
    $this->responses = [['code' => 'MessageRejected', 'message' => 'Message too large']];
    $event = $this->deliver(['send_to' => "first@example.com\nsecond@example.com"], ['copy' => [$this->photo]]);

    $recipients = collect($event->data->email->recipients)->keyBy('address');
    expect($event->status)->toBe('accepted')
        ->and($this->requests)->toHaveCount(3)
        ->and($recipients['first@example.com']->size_fallback->cause)->toBe('provider')
        ->and($recipients['first@example.com']->linked_images)->toBe(2)
        ->and($recipients['second@example.com']->size_fallback ?? null)->toBeNull()
        ->and($recipients['second@example.com']->linked_images ?? 0)->toBe(0)
        ->and(quoted_printable_decode($this->requests[1]))->toContain('photo.jpg', 'signature=')->not->toContain('cid:');

    foreach ([$this->requests[0], $this->requests[2]] as $message) {
        preg_match_all('/src="cid:([^"]+)"/', quoted_printable_decode($message), $matches);
        expect($matches[1])->toHaveCount(2)
            ->and($matches[1][0])->toBe($matches[1][1])
            ->and(substr_count($message, 'Content-Type: image/jpeg'))->toBe(1)
            ->and(preg_replace('/\r\n[ \t]+/', ' ', $message))->toContain('Content-ID: <'.$matches[1][0].'>');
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

    $event = MemoryHeadroom::with($headroom, fn (): FormIntegrationsEvent => $this->deliver([], ['photos' => $photos]));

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

it('distinguishes a missing image from a linked original across recipients and retries', function (): void {
    $missing = 'missing_'.Str::uuid().'.jpg';
    $this->responses = [null, ['code' => 'MessageRejected', 'message' => 'Message too large']];
    $event = $this->deliver(['send_to' => "first@example.com\nsecond@example.com"], [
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

    MemoryHeadroom::with(128, function () use ($notification): void {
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

    $event = MemoryHeadroom::with(64, fn (): FormIntegrationsEvent => $this->deliver([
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

    $event = MemoryHeadroom::with(20, $this->deliver(...));
    $recipient = array_values((array) $event->data->email->recipients)[0];
    expect($recipient->status)->toBe('accepted')->and($recipient->linked_images)->toBe(1)
        ->and(quoted_printable_decode($this->requests[0]))->toContain('photo.jpg', 'signature=');
});
