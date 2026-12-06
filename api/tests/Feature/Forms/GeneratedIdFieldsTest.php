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
