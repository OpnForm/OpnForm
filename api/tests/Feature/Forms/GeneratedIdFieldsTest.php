<?php

use App\Http\Resources\FormResource;
use Illuminate\Support\Str;

function formWithGeneratedIds($test)
{
    $user = $test->actingAsBusinessUser();
    $workspace = $test->createUserWorkspace($user);

    return $test->createForm($user, $workspace, [
        'editable_submissions' => true,
        'properties' => [
            ['id' => 'name', 'type' => 'text', 'name' => 'Name', 'required' => false],
            ['id' => 'ticket', 'type' => 'text', 'name' => 'Ticket ID', 'hidden' => true, 'required' => false, 'generates_auto_increment_id' => true],
            ['id' => 'reference', 'type' => 'text', 'name' => 'Reference', 'hidden' => true, 'required' => false, 'generates_uuid' => true],
        ],
    ]);
}

it('generates IDs on the server, whatever the answer sends', function (): void {
    $form = formWithGeneratedIds($this);
    $sentUuid = Str::uuid()->toString();

    $this->postJson(route('forms.answer', $form->slug), [
        'name' => 'First',
        'ticket' => '999',
        'reference' => $sentUuid,
    ])->assertSuccessful();

    $data = $form->submissions()->first()->data;
    expect($data['ticket'])->toBe('1');
    expect($data['reference'])->not->toBe($sentUuid);
    expect(Str::isUuid($data['reference']))->toBeTrue();
});

it('keeps the generated IDs when a submission is edited', function (): void {
    $form = formWithGeneratedIds($this);

    $response = $this->postJson(route('forms.answer', $form->slug), [
        'name' => 'Original',
    ])->assertSuccessful();
    $submission = $form->submissions()->first();
    $original = $submission->data;

    $this->postJson(route('forms.answer', $form->slug), [
        'name' => 'Edited',
        'ticket' => '999',
        'reference' => Str::uuid()->toString(),
        'submission_id' => $response->json('submission_id'),
    ])->assertSuccessful();

    $submission->refresh();
    expect($submission->data['name'])->toBe('Edited');
    expect($submission->data['ticket'])->toBe($original['ticket']);
    expect($submission->data['reference'])->toBe($original['reference']);
});

it('generates a UUID when an existing text field is switched to UUID generation', function (): void {
    $form = formWithGeneratedIds($this);
    $properties = $form->properties;
    $properties[2]['generates_uuid'] = false;
    $form->update(['properties' => $properties]);

    $response = $this->postJson(route('forms.answer', $form->slug), [
        'name' => 'Original',
        'reference' => 'legacy-reference',
    ])->assertSuccessful();
    $submission = $form->submissions()->first();
    expect($submission->data['reference'])->toBe('legacy-reference');

    $properties[2]['generates_uuid'] = true;
    $form->update(['properties' => $properties]);
    $this->postJson(route('forms.answer', $form->slug), [
        'name' => 'Edited',
        'submission_id' => $response->json('submission_id'),
    ])->assertSuccessful();

    expect(Str::isUuid($submission->fresh()->data['reference']))->toBeTrue();
});

it('allocates a sequence when a draft predates sequence generation', function (string $legacyTicket, bool $autosave): void {
    $form = formWithGeneratedIds($this);
    $properties = $form->properties;
    $nameId = Str::uuid()->toString();
    $properties[0]['id'] = $nameId;
    $properties[1]['generates_auto_increment_id'] = false;
    $form->update(['properties' => $properties, 'enable_partial_submissions' => true]);

    $response = $this->postJson(route('forms.answer', $form->slug), [
        $nameId => 'Draft',
        'ticket' => $legacyTicket,
        'is_partial' => true,
    ])->assertSuccessful();
    $submissionId = $response->json('submission_hash');
    $submission = $form->submissions()->first();
    expect($submission->data['ticket'])->toBe($legacyTicket);

    $properties[1]['generates_auto_increment_id'] = true;
    $form->update(['properties' => $properties]);

    if ($autosave) {
        $this->postJson(route('forms.answer', $form->slug), [
            $nameId => 'Draft again',
            'submission_id' => $submissionId,
            'is_partial' => true,
        ])->assertSuccessful();
        expect($submission->fresh()->data)->not->toHaveKey('ticket');
    }

    $this->postJson(route('forms.answer', $form->slug), [
        $nameId => 'Completed',
        'submission_id' => $submissionId,
    ])->assertSuccessful();

    expect($submission->fresh()->data['ticket'])->toBe('1');

    $this->postJson(route('forms.answer', $form->slug), [
        $nameId => 'Next',
    ])->assertSuccessful();
    expect($form->submissions()->latest('id')->first()->data['ticket'])->toBe('2');
})->with([
    'with another autosave' => ['legacy-ticket', true],
    'without another autosave' => ['legacy-ticket', false],
    'with numeric text' => ['1', false],
]);

it('does not use a generated ID in automatic response matching', function (string $generatedField): void {
    $form = formWithGeneratedIds($this);
    $form->update(['database_fields_update' => ['name', $generatedField]]);

    $this->postJson(route('forms.answer', $form->slug), ['name' => 'Original'])->assertSuccessful();
    $original = $form->submissions()->sole();

    $this->postJson(route('forms.answer', $form->slug), [
        'name' => 'Original',
        $generatedField => $original->data[$generatedField],
    ])->assertSuccessful();

    expect($form->submissions()->count())->toBe(2);
    expect($original->fresh()->data)->toBe($original->data);
})->with(['ticket', 'reference']);

it('rejects adding a generated ID to the matching fields', function (string $generatedField): void {
    $form = formWithGeneratedIds($this);
    $payload = (new FormResource($form))->toArray(request());
    $payload['database_fields_update'] = ['name', $generatedField];

    $this->putJson(route('open.forms.update', $form), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('database_fields_update');

    unset($payload['slug']);
    $this->postJson(route('open.forms.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('database_fields_update');
})->with(['ticket', 'reference']);

it('treats a numeric matching ID and its string form as the same generated field', function (): void {
    $form = formWithGeneratedIds($this);
    $payload = (new FormResource($form))->toArray(request());
    $payload['properties'][2]['id'] = '123';
    $payload['database_fields_update'] = ['name', 123];

    $this->putJson(route('open.forms.update', $form), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('database_fields_update');
});

it('returns validation errors for malformed generated field IDs', function (): void {
    $form = formWithGeneratedIds($this);
    $payload = (new FormResource($form))->toArray(request());
    $payload['properties'][2]['id'] = ['invalid'];
    $payload['database_fields_update'] = ['name', 123];

    $this->putJson(route('open.forms.update', $form), $payload)->assertUnprocessable();
});

it('rejects enabling ID generation on a saved matching field', function (): void {
    $form = formWithGeneratedIds($this);
    $form->update(['database_fields_update' => ['name']]);
    $payload = (new FormResource($form))->toArray(request());
    $payload['properties'][0]['generates_uuid'] = true;
    unset($payload['database_fields_update']);

    $this->putJson(route('open.forms.update', $form), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('database_fields_update');
});

it('allows unrelated edits to existing matching settings and lets users remove the generated ID', function (): void {
    $form = formWithGeneratedIds($this);
    $form->update(['database_fields_update' => ['name', 'reference']]);
    $payload = (new FormResource($form))->toArray(request());
    $payload['title'] = 'Updated form title';

    $this->putJson(route('open.forms.update', $form), $payload)->assertSuccessful();
    expect($form->fresh()->title)->toBe('Updated form title');
    expect($form->fresh()->database_fields_update)->toBe(['name', 'reference']);

    $payload['database_fields_update'] = ['name'];
    $this->putJson(route('open.forms.update', $form), $payload)->assertSuccessful();
    expect($form->fresh()->database_fields_update)->toBe(['name']);
});
