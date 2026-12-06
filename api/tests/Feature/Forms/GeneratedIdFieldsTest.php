<?php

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

it('generates IDs on the server, whatever the answer sends', function () {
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

it('keeps the generated IDs when a submission is edited', function () {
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

it('generates a UUID when an existing text field is switched to UUID generation', function () {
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

it('allocates a sequence when a draft predates sequence generation', function (string $legacyTicket, bool $autosave) {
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


it('does not use a generated ID in automatic response matching', function (string $generatedField) {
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
