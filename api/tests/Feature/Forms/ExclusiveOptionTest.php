<?php

function formWithExclusiveOption($test, array $field = [])
{
    $user = $test->actingAsUser();
    $workspace = $test->createUserWorkspace($user);
    $form = $test->createForm($user, $workspace);
    $form->properties = array_merge($form->properties, [array_merge([
        'id' => 'allergies',
        'name' => 'Allergies',
        'type' => 'multi_select',
        'required' => true,
        'allow_creation' => true,
        'multi_select' => ['options' => [
            ['id' => 'nuts', 'name' => 'Nuts'],
            ['id' => 'gluten', 'name' => 'Gluten'],
            ['id' => 'none', 'name' => 'None of the above', 'exclusive' => true],
        ]],
    ], $field)]);
    $form->save();

    return $form;
}

it('accepts an exclusive option chosen alone', function (): void {
    $form = formWithExclusiveOption($this);

    $this->postJson(route('forms.answer', $form->slug), $this->generateFormSubmissionData($form, [
        'allergies' => ['None of the above'],
    ]))->assertSuccessful();
});

it('rejects an exclusive option chosen with other answers', function (array $answers): void {
    $form = formWithExclusiveOption($this);

    $this->postJson(route('forms.answer', $form->slug), $this->generateFormSubmissionData($form, [
        'allergies' => $answers,
    ]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['allergies' => '"None of the above" cannot be chosen with other answers.']);
})->with([
    'with an option' => [['Nuts', 'None of the above']],
    'with an own answer' => [['None of the above', 'Shellfish']],
    'by its id' => [['nuts', 'none']],
]);

it('lets staff save a submission whose stored answer combines an exclusive option with others', function (): void {
    $form = formWithExclusiveOption($this);
    $submission = new \App\Models\Forms\FormSubmission([
        'data' => ['allergies' => ['Nuts', 'None of the above']],
        'status' => \App\Models\Forms\FormSubmission::STATUS_COMPLETED,
    ]);
    $submission->form_id = $form->id;
    $submission->save();

    $this->putJson(route('open.forms.submissions.update', ['form' => $form->id, 'submission_id' => $submission->id]), [
        'allergies' => ['Nuts', 'None of the above'],
    ])->assertOk();
});

it('takes an exclusive option alone as a whole answer whatever the minimum, but not other answers', function (): void {
    $form = formWithExclusiveOption($this, ['min_selection' => 2]);

    $this->postJson(route('forms.answer', $form->slug), $this->generateFormSubmissionData($form, [
        'allergies' => ['None of the above'],
    ]))->assertSuccessful();

    $this->postJson(route('forms.answer', $form->slug), $this->generateFormSubmissionData($form, [
        'allergies' => ['Nuts'],
    ]))->assertStatus(422)->assertJsonValidationErrors('allergies');
});

it('keeps the exclusive setting when the form is saved', function (): void {
    $form = formWithExclusiveOption($this);
    $formData = (new \App\Http\Resources\FormResource($form))->toArray(request());

    $this->putJson(route('open.forms.update', $form), $formData)->assertSuccessful();

    expect(collect($form->fresh()->properties)->firstWhere('id', 'allergies')['multi_select']['options'][2])
        ->toMatchArray(['name' => 'None of the above', 'exclusive' => true]);
});
