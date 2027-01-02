<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function drawnSignature(): string
{
    return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
}

function formWithSignature($test)
{
    $user = $test->actingAsUser();
    $workspace = $test->createUserWorkspace($user);

    return $test->createForm($user, $workspace, [
        'properties' => [
            ['id' => 'signature', 'name' => 'Signature', 'type' => 'signature', 'hidden' => false, 'required' => true],
        ],
    ]);
}

it('accepts a signature drawn on the pad', function (): void {
    Storage::fake();
    $form = formWithSignature($this);

    $this->postJson(route('forms.answer', $form->slug), ['signature' => drawnSignature()])
        ->assertSuccessful();

    expect($form->submissions()->first()->data['signature'])->toStartWith('sign_');
});

it('rejects a data URL that is not a PNG image', function (string $value): void {
    Storage::fake();
    $form = formWithSignature($this);

    $this->postJson(route('forms.answer', $form->slug), ['signature' => $value])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['signature' => 'must be an image']);

    expect($form->submissions()->count())->toBe(0);
})->with([
    'html' => 'data:text/html;base64,' . base64_encode('<script>alert(1)</script>'),
    'text labelled as a PNG' => 'data:image/png;base64,' . base64_encode('not an image'),
    'not base64' => 'data:image/png;base64,***',
]);

it('accepts an uploaded signature of the types the input offers', function (): void {
    Storage::fake();
    $form = formWithSignature($this);

    $upload = $this->post('/upload-file', [
        'file' => UploadedFile::fake()->image('my-signature.png'),
    ])->assertCreated();

    $this->postJson(route('forms.answer', $form->slug), [
        'signature' => 'my-signature_' . $upload->json('uuid') . '.png',
    ])->assertSuccessful();
});

it('rejects an uploaded signature of another type', function (): void {
    Storage::fake();
    $form = formWithSignature($this);

    $upload = $this->post('/upload-file', [
        'file' => UploadedFile::fake()->createWithContent('notes.txt', 'safe content'),
    ])->assertCreated();

    $this->postJson(route('forms.answer', $form->slug), [
        'signature' => 'notes_' . $upload->json('uuid') . '.txt',
    ])->assertStatus(422)->assertJsonValidationErrors(['signature' => 'Incorrect file type']);

    expect($form->submissions()->count())->toBe(0);
});

it('rejects a signature file that was never uploaded', function (): void {
    Storage::fake();
    $form = formWithSignature($this);

    $this->postJson(route('forms.answer', $form->slug), [
        'signature' => 'missing_' . \Illuminate\Support\Str::uuid() . '.png',
    ])->assertStatus(422)->assertJsonValidationErrors(['signature' => 'Invalid file']);
});

it('keeps an uploaded signature whatever its file name', function (string $name): void {
    Storage::fake();
    $form = formWithSignature($this);

    $upload = $this->post('/upload-file', [
        'file' => UploadedFile::fake()->image($name),
    ])->assertCreated();

    $this->postJson(route('forms.answer', $form->slug), [
        'signature' => pathinfo($name, PATHINFO_FILENAME) . '_' . $upload->json('uuid') . '.png',
    ])->assertSuccessful();

    $stored = $form->submissions()->first()->data['signature'] ?? null;
    expect($stored)->toBeString()->toContain($upload->json('uuid'));
})->with([
    'brackets' => 'Signature (1).png',
    'an apostrophe' => "John's signature.png",
    'an accent' => 'Zoë.png',
    'a comma' => 'Smith, John.png',
]);
