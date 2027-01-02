<?php

use App\Models\Forms\FormSubmission;

function formWithField($test, array $field)
{
    $user = $test->actingAsUser();
    $workspace = $test->createUserWorkspace($user);
    $form = $test->createForm($user, $workspace);
    $form->properties = array_merge($form->properties, [array_merge([
        'id' => 'limited_field',
        'name' => 'Limited field',
        'hidden' => false,
        'required' => false,
    ], $field)]);
    $form->update();

    return $form;
}

function answerField($test, $form, $value)
{
    return $test->postJson(
        route('forms.answer', $form->slug),
        $test->generateFormSubmissionData($form, ['limited_field' => $value])
    );
}

it('enforces max_char_limit on text, email, url and simple phone fields', function (array $field, string $atLimit, string $overLimit): void {
    $form = formWithField($this, $field);

    answerField($this, $form, $atLimit)->assertSuccessful();
    answerField($this, $form, $overLimit)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['limited_field' => 'may not be greater than 20 characters']);
})->with([
    'text' => [['type' => 'text', 'max_char_limit' => 20], str_repeat('a', 20), str_repeat('a', 21)],
    'multi-line text' => [['type' => 'text', 'multi_lines' => true, 'max_char_limit' => 20], str_repeat('a', 20), str_repeat('a', 21)],
    'masked text' => [['type' => 'text', 'input_mask' => '9?9?9?9?9?9?9?9?9?9?9?9?9?9?9?9?9?9?9?9?9?9?', 'max_char_limit' => 20], str_repeat('1', 20), str_repeat('1', 21)],
    'email' => [['type' => 'email', 'max_char_limit' => 20], 'abcdefgh@example.com', 'abcdefghi@example.com'],
    'url' => [['type' => 'url', 'max_char_limit' => 20], 'https://example.co/a', 'https://example.co/ab'],
    'simple phone' => [['type' => 'phone_number', 'use_simple_text_input' => true, 'max_char_limit' => 20], str_repeat('1', 20), str_repeat('1', 21)],
]);

it('counts multi-byte characters as one', function (): void {
    $form = formWithField($this, ['type' => 'text', 'max_char_limit' => 3]);

    answerField($this, $form, 'éàü')->assertSuccessful();
});

it('counts the text of a rich text answer, not its HTML', function (): void {
    $form = formWithField($this, ['type' => 'rich_text', 'max_char_limit' => 5]);

    answerField($this, $form, '<p><strong>Hello</strong></p>')->assertSuccessful();
    answerField($this, $form, "<p>Hi</p>\n<p>&amp;<br>é😀</p>")->assertSuccessful();
    answerField($this, $form, '<p>Hi</p><p>&amp;<br>é😀!</p>')->assertUnprocessable();
    answerField($this, $form, '<p>Hello!</p>')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['limited_field' => 'may not be greater than 5 characters']);
});

it('counts the characters of a number, not its value', function (): void {
    $form = formWithField($this, ['type' => 'number', 'max_char_limit' => 3]);

    answerField($this, $form, '999')->assertSuccessful();
    answerField($this, $form, 1000)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['limited_field' => 'may not be greater than 3 characters']);
});

it('only accepts a rating the stars can give', function (): void {
    $form = formWithField($this, ['type' => 'rating', 'rating_max_value' => 5]);

    answerField($this, $form, 5)->assertSuccessful();
    answerField($this, $form, 0)->assertSuccessful();
    answerField($this, $form, 6)->assertStatus(422)->assertJsonValidationErrors(['limited_field' => 'must be between 0 and 5']);
    answerField($this, $form, -1)->assertStatus(422)->assertJsonValidationErrors(['limited_field' => 'must be between 0 and 5']);
    answerField($this, $form, 2.5)->assertStatus(422)->assertJsonValidationErrors(['limited_field' => 'must be an integer']);
});

it('only accepts a scale or slider value the input can give', function (array $field, array $valid, array $outOfRange, array $offStep): void {
    $form = formWithField($this, $field);

    foreach ($valid as $value) {
        answerField($this, $form, $value)->assertSuccessful();
    }
    foreach ($outOfRange as $value) {
        answerField($this, $form, $value)->assertStatus(422)->assertJsonValidationErrors(['limited_field' => 'must be between']);
    }
    foreach ($offStep as $value) {
        answerField($this, $form, $value)->assertStatus(422)->assertJsonValidationErrors(['limited_field' => 'is invalid']);
    }
})->with([
    'scale' => [['type' => 'scale', 'scale_min_value' => 1, 'scale_max_value' => 5, 'scale_step_value' => 1], [1, 3, 5], [0, 6], [2.5]],
    'scale with a decimal step' => [['type' => 'scale', 'scale_min_value' => 1, 'scale_max_value' => 2, 'scale_step_value' => 0.1], [1.2000000000000002, 1.5, 2], [0.9, 2.1], [1.25]],
    'slider' => [['type' => 'slider', 'slider_min_value' => 0, 'slider_max_value' => 50, 'slider_step_value' => 5], [0, 25, 50], [-5, 55], [7]],
]);

it('takes one file when the field does not allow multiple', function (): void {
    $form = formWithField($this, ['type' => 'files', 'multiple' => false]);

    answerField($this, $form, ['a_' . \Illuminate\Support\Str::uuid() . '.pdf', 'b_' . \Illuminate\Support\Str::uuid() . '.pdf'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['limited_field' => 'may not have more than 1 items']);
});

it('rejects a phone number of a country the field leaves out', function (): void {
    $form = formWithField($this, ['type' => 'phone_number', 'unavailable_countries' => ['US']]);

    answerField($this, $form, '+12025550123')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['limited_field' => 'does not have a valid country code']);

    answerField($this, $form, 'FR+33749119783')->assertSuccessful();
    answerField($this, $form, 'US+12025550123')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['limited_field' => 'does not have a valid country code']);
});

it('allows a team note edit alongside an unchanged historical long answer', function (): void {
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'properties' => [
            ['id' => 'name', 'name' => 'Name', 'type' => 'text', 'hidden' => false, 'required' => false, 'max_char_limit' => 3],
            ['id' => 'note', 'name' => 'Note', 'type' => 'text', 'hidden' => false, 'required' => false],
        ],
    ]);
    $submission = $form->submissions()->create([
        'data' => ['name' => 'Alice', 'note' => 'Old'],
        'status' => FormSubmission::STATUS_COMPLETED,
    ]);
    $this->putJson(route('open.forms.submissions.update', ['form' => $form, 'submission_id' => $submission->id]), [
        'name' => 'Alice',
        'note' => 'Edited',
    ])->assertSuccessful();
    expect($submission->fresh()->data['note'])->toBe('Edited');
});

it('accepts a submission omitting an optional phone with historical country configuration', function (): void {
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $fields = [
        ['id' => 'name', 'name' => 'Name', 'type' => 'text', 'required' => true],
        ['id' => 'phone', 'name' => 'Phone', 'type' => 'phone_number', 'required' => false, 'unavailable_countries' => 'US'],
    ];
    expect(validator(['properties' => $fields], ['properties' => [new App\Rules\FormPropertiesRule($workspace)]])->passes())->toBeTrue();
    $form = $this->createForm($user, $workspace, ['properties' => $fields]);
    $this->postJson(route('forms.answer', ['form' => $form->slug]), ['name' => 'Alice'])->assertSuccessful();
});

it('applies the public slider defaults to an incomplete legacy configuration', function (): void {
    $form = formWithField($this, [
        'type' => 'slider',
        'slider_min_value' => '10',
        'slider_max_value' => '50',
        'slider_step_value' => '',
    ]);

    answerField($this, $form, 15)->assertSuccessful();
    answerField($this, $form, 11)->assertUnprocessable();
});

it('accepts a legacy inverted slider at its only displayed value', function (): void {
    $form = formWithField($this, [
        'type' => 'slider',
        'slider_min_value' => 60,
        'slider_max_value' => 50,
    ]);

    answerField($this, $form, 60)->assertSuccessful();
    answerField($this, $form, 61)->assertUnprocessable();
});

it('accepts a configured prefill that a respondent cannot change', function (array $state): void {
    $form = formWithField($this, array_merge([
        'type' => 'text',
        'max_char_limit' => 3,
        'prefill' => 'Alice',
    ], $state));

    answerField($this, $form, 'Alice')->assertSuccessful();
    answerField($this, $form, 'Other')->assertUnprocessable();
})->with([
    'hidden field' => [['hidden' => true]],
    'disabled field' => [['disabled' => true]],
]);

it('compares the normalized answer with an uneditable configured prefill', function (array $field, mixed $answer, mixed $different): void {
    $form = formWithField($this, array_merge($field, ['hidden' => true]));

    answerField($this, $form, $answer)->assertSuccessful();
    answerField($this, $form, $different)->assertUnprocessable();
})->with([
    'numeric' => [['type' => 'scale', 'prefill' => '12'], 12, 13],
    'trimmed' => [['type' => 'text', 'prefill' => ' Alice ', 'max_char_limit' => 3], ' Alice ', 'Other'],
    'rich text' => [
        ['type' => 'rich_text', 'prefill' => '<p class="editor-style">Alice</p>', 'max_char_limit' => 3],
        '<p class="editor-style">Alice</p>',
        '<p>Other</p>',
    ],
]);

it('applies the field limit according to the effective disabled state', function (bool $initiallyDisabled, string $action, int $status): void {
    $form = formWithField($this, [
        'type' => 'text',
        'max_char_limit' => 3,
        'prefill' => 'Alice',
        'disabled' => $initiallyDisabled,
        'logic' => [
            'actions' => [$action],
            'conditions' => ['operatorIdentifier' => 'and', 'children' => [[
                'identifier' => 'other',
                'value' => [
                    'operator' => 'is_empty',
                    'property_meta' => ['id' => 'other', 'type' => 'email'],
                    'value' => true,
                ],
            ]]],
        ],
    ]);
    $form->update(['properties' => array_merge($form->properties, [
        ['id' => 'other', 'name' => 'Other', 'type' => 'email', 'required' => false],
    ])]);

    $this->postJson(route('forms.answer', $form->slug), [
        'limited_field' => 'Alice',
    ])->assertStatus($status);
})->with([
    'disabled by logic' => [false, 'disable-block', 200],
    'enabled by logic' => [true, 'enable-block', 422],
]);

it('accepts a configured prefill when the field name is exempt from HTTP trimming', function (): void {
    $form = formWithField($this, [
        'id' => 'password',
        'type' => 'text',
        'hidden' => true,
        'prefill' => ' Alice ',
        'max_char_limit' => 3,
    ]);

    $this->postJson(route('forms.answer', $form->slug), [
        'password' => ' Alice ',
    ])->assertSuccessful();
});

it('lets a respondent keep an existing hidden answer while editing the visible answer', function (): void {
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $fields = [
        ['id' => 'name', 'name' => 'Name', 'type' => 'text', 'required' => true],
        ['id' => 'channel', 'name' => 'Channel', 'type' => 'text', 'hidden' => true],
    ];
    $form = $this->createForm($user, $workspace, [
        'editable_submissions' => true,
        'properties' => $fields,
    ]);

    $response = $this->postJson(route('forms.answer', $form->slug), [
        'name' => 'Original', 'channel' => 'Partner',
    ])->assertSuccessful();
    expect($response->json('submission_id'))->not->toBeNull();
    $this->getJson(route('forms.fetchSubmission', [$form->slug, $response->json('submission_id')]))
        ->assertSuccessful()->assertJsonPath('status', FormSubmission::STATUS_COMPLETED);

    $fields[1]['max_char_limit'] = 3;
    $form->update(['properties' => $fields]);

    $this->postJson(route('forms.answer', $form->slug), [
        'name' => 'Edited',
        'channel' => 'Partner',
        'submission_id' => $response->json('submission_id'),
    ])->assertSuccessful();
    expect($form->submissions()->first()->data['name'])->toBe('Edited');

    $this->postJson(route('forms.answer', $form->slug), [
        'name' => 'Edited again',
        'channel' => 'Different',
        'submission_id' => $response->json('submission_id'),
    ])->assertUnprocessable();
});

it('enforces field limits when a previously saved draft is finalized', function (): void {
    $user = $this->actingAsBusinessUser();
    $workspace = $this->createUserWorkspace($user);
    $fieldId = \Illuminate\Support\Str::uuid()->toString();
    $form = $this->createForm($user, $workspace, [
        'editable_submissions' => true,
        'enable_partial_submissions' => true,
        'properties' => [
            ['id' => $fieldId, 'name' => 'Channel', 'type' => 'text', 'max_char_limit' => 3],
        ],
    ]);

    $draft = $this->postJson(route('forms.answer', $form->slug), [
        $fieldId => 'Partner',
        'is_partial' => true,
    ])->assertSuccessful();
    $this->getJson(route('forms.fetchSubmission', [$form->slug, $draft->json('submission_hash')]))
        ->assertSuccessful()->assertJsonPath('status', FormSubmission::STATUS_PARTIAL);

    $this->postJson(route('forms.answer', $form->slug), [
        $fieldId => 'Partner',
        'submission_id' => $draft->json('submission_hash'),
    ])->assertUnprocessable()->assertJsonValidationErrors([$fieldId]);
});
