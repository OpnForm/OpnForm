<?php

use App\Http\Resources\FormResource;
use App\Models\Forms\Form;
use App\Service\Forms\FormSubmissionProcessor;

it('processes synchronously with editable submissions', function (): void {
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'editable_submissions' => true
    ]);

    $processor = new FormSubmissionProcessor();
    expect($processor->shouldProcessSynchronously($form))->toBeTrue();
});

it('processes synchronously with UUID field in redirect URL', function (): void {
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'redirect_url' => 'https://example.com/{field_1}',
        'properties' => [
            [
                'id' => 'field_1',
                'type' => 'text',
                'generates_uuid' => true,
                'name' => 'UUID Field'
            ]
        ]
    ]);

    $processor = new FormSubmissionProcessor();
    expect($processor->shouldProcessSynchronously($form))->toBeTrue();
});

it('processes synchronously with auto increment field in redirect URL', function (): void {
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'redirect_url' => 'https://example.com/{field_1}',
        'properties' => [
            [
                'id' => 'field_1',
                'type' => 'text',
                'generates_auto_increment_id' => true,
                'name' => 'Auto Increment Field'
            ]
        ]
    ]);

    $processor = new FormSubmissionProcessor();
    expect($processor->shouldProcessSynchronously($form))->toBeTrue();
});

it('processes asynchronously with no generated fields in redirect URL', function (): void {
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'redirect_url' => 'https://example.com/{field_1}',
        'properties' => [
            [
                'id' => 'field_1',
                'type' => 'text',
                'name' => 'Regular Field'
            ]
        ]
    ]);

    $processor = new FormSubmissionProcessor();
    expect($processor->shouldProcessSynchronously($form))->toBeFalse();
});

it('processes asynchronously when generated field is not used in redirect URL', function (): void {
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'redirect_url' => 'https://example.com/{field_2}',
        'properties' => [
            [
                'id' => 'field_1',
                'type' => 'text',
                'generates_uuid' => true,
                'name' => 'UUID Field'
            ],
            [
                'id' => 'field_2',
                'type' => 'text',
                'name' => 'Regular Field'
            ]
        ]
    ]);

    $processor = new FormSubmissionProcessor();
    expect($processor->shouldProcessSynchronously($form))->toBeFalse();
});

it('processes asynchronously with no redirect URL', function (): void {
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'redirect_url' => null,
        'properties' => [
            [
                'id' => 'field_1',
                'type' => 'text',
                'generates_uuid' => true,
                'name' => 'UUID Field'
            ]
        ]
    ]);

    $processor = new FormSubmissionProcessor();
    expect($processor->shouldProcessSynchronously($form))->toBeFalse();
});

it('formats redirect data correctly for pro users', function (): void {
    $user = $this->actingAsProUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'redirect_url' => 'https://example.com/<span mention mention-field-id="field_1"></span>'
    ]);

    $processor = new FormSubmissionProcessor();
    $redirectData = $processor->getRedirectData($form, [
        'field_1' => 'test-value'
    ]);

    expect($redirectData)->toBe([
        'redirect' => true,
        'redirect_url' => 'https://example.com/test-value',
        'redirect_url_is_static' => false,
    ]);
});

it('keeps a redirect with a mention private even when the answer matches its fallback', function (): void {
    $user = $this->actingAsProUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user), [
        'redirect_url' => 'https://example.com/<span mention mention-field-id="field_1" mention-fallback="Yes"></span>',
    ]);

    $data = (new FormSubmissionProcessor())->getRedirectData($form, ['field_1' => 'Yes']);

    expect($data['redirect_url'])->toBe('https://example.com/Yes')
        ->and($data['redirect_url_is_static'])->toBeFalse();
});

it('returns the exact HTTPS destination after saving a public Pro submission', function (string $storedUrl, string $destination): void {
    $user = $this->actingAsProUser();
    $workspace = $this->createUserWorkspace($user);
    $draft = $this->makeForm($user, $workspace, ['redirect_url' => $storedUrl]);
    $created = $this->postJson(route('open.forms.store'), (new FormResource($draft))->toArray(request()))
        ->assertSuccessful();
    $form = Form::findOrFail($created->json('form.id'));
    $payload = $this->generateFormSubmissionData($form);
    $this->actingAsGuest();

    $response = $this->postJson(route('forms.answer', $form), $payload)->assertOk();

    expect($form->submissions()->count())->toBe(1);
    $response->assertJson(['redirect' => true, 'redirect_url' => $destination, 'redirect_url_is_static' => true]);
})->with([
    'plain HTTPS URL' => ['https://destination.test/thanks', 'https://destination.test/thanks'],
    'literal entity-like query parameter from the API' => [
        'https://destination.test/thanks?source=form&copy;=receipt',
        'https://destination.test/thanks?source=form&copy;=receipt',
    ],
    'literal entity-like fragment from the API' => [
        'https://destination.test/thanks#step&num;2',
        'https://destination.test/thanks#step&num;2',
    ],
    'editor-escaped query delimiter' => [
        'https://destination.test/thanks?source=form&amp;status=ok',
        'https://destination.test/thanks?source=form&status=ok',
    ],
    'legacy uppercase named delimiter' => [
        'https://destination.test/thanks?source=form&AMP;status=ok',
        'https://destination.test/thanks?source=form&status=ok',
    ],
    'legacy decimal delimiter' => [
        'https://destination.test/thanks?source=form&#038;status=ok',
        'https://destination.test/thanks?source=form&status=ok',
    ],
    'legacy hexadecimal delimiter' => [
        'https://destination.test/thanks?source=form&#X026;status=ok',
        'https://destination.test/thanks?source=form&status=ok',
    ],
    'legacy decimal delimiter without terminator' => [
        'https://destination.test/thanks?source=form&#038status=ok',
        'https://destination.test/thanks?source=form&status=ok',
    ],
    'legacy hexadecimal delimiter without terminator' => [
        'https://destination.test/thanks?source=form&#x26status=ok',
        'https://destination.test/thanks?source=form&status=ok',
    ],
    'legacy encoded whitespace at the end of the URL' => [
        'https://destination.test/thanks?source=form&Tab;&#13;&NewLine;&#32;',
        'https://destination.test/thanks?source=form',
    ],
    'legacy escaped newline at the end of the URL' => [
        'https://destination.test/thanks?source=form\n',
        'https://destination.test/thanks?source=form',
    ],
    'literal entity-like query parameter from the editor' => [
        'https://destination.test/thanks?source=form&amp;copy;=receipt',
        'https://destination.test/thanks?source=form&copy;=receipt',
    ],
    'editor-escaped comparison operators' => [
        'https://destination.test/thanks?msg=&lt;3&amp;comparison=10&gt;5',
        'https://destination.test/thanks?msg=<3&comparison=10>5',
    ],
    'literal entity text pasted into the editor' => [
        'https://destination.test/thanks?source=form&amp;lt;',
        'https://destination.test/thanks?source=form&lt;',
    ],
]);

it('ignores invalid stored redirects', function (string $storedUrl): void {
    $user = $this->actingAsProUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'redirect_url' => $storedUrl,
    ]);

    expect((new FormSubmissionProcessor())->getRedirectData($form, []))
        ->toBe(['redirect' => false]);
})->with([
    'unsupported scheme' => 'ftp://example.com/thanks',
    'malformed HTTPS URL' => 'https://',
    'encoded non-breaking space from the editor' => 'https://destination.test/thanks?source=form&nbsp;',
    'encoded tab inside the URL' => 'https://destination.test/thanks?source=form&Tab;status=ok',
    'encoded line feed inside the URL' => 'https://destination.test/thanks?source=form&NewLine;status=ok',
    'encoded carriage return inside the URL' => 'https://destination.test/thanks?source=form&#13;status=ok',
    'escaped newline inside the URL' => 'https://destination.test/thanks?source=form\nstatus=ok',
]);

it('returns no redirect for non-pro users', function (): void {
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'redirect_url' => 'https://example.com/<span mention mention-field-id="field_1"></span>'
    ]);

    $processor = new FormSubmissionProcessor();
    $redirectData = $processor->getRedirectData($form, [
        'field_1' => 'test-value'
    ]);

    expect($redirectData)->toBe([
        'redirect' => false
    ]);
});


describe('Clear Empty Fields On Update', function (): void {
    it('sends empty values when editing submission via unique URL', function (): void {
        $user = $this->actingAsBusinessUser();
        $workspace = $this->createUserWorkspace($user);
        $form = $this->createForm($user, $workspace, [
            'editable_submissions' => true,
            'clear_empty_fields_on_update' => false, // Default safe mode
        ]);

        // Submit initial form with data
        $initialData = $this->generateFormSubmissionData($form);
        $response = $this->postJson(route('forms.answer', $form), $initialData)
            ->assertSuccessful();

        $submissionId = $response->json('submission_id');

        // Edit submission with empty field (should still send empty to clear it)
        $editData = $this->generateFormSubmissionData($form);
        // Clear one field to test empty value handling
        $firstFieldKey = array_key_first($editData);
        $editData[$firstFieldKey] = null;
        $editData['submission_id'] = $submissionId;

        $this->postJson(route('forms.answer', $form), $editData)
            ->assertSuccessful()
            ->assertJson([
                'type' => 'success',
                'message' => 'Form submission saved.',
            ]);
    });

    it('respects clear_empty_fields_on_update=false for field-matching updates', function (): void {
        $user = $this->actingAsBusinessUser();
        $workspace = $this->createUserWorkspace($user);
        $form = $this->createForm($user, $workspace, [
            'database_fields_update' => ['field_id_for_email'], // Match by email
            'clear_empty_fields_on_update' => false, // Default: don't clear empty fields
        ]);

        // Submit initial form
        $initialData = $this->generateFormSubmissionData($form);
        $this->postJson(route('forms.answer', $form), $initialData)
            ->assertSuccessful();

        // Update same record with empty field (should be skipped, not sent to Notion)
        $updateData = $this->generateFormSubmissionData($form);
        // Get the first field key to clear it
        $fieldKeys = array_keys($updateData);
        $fieldToClear = $fieldKeys[0];
        $updateData[$fieldToClear] = null; // Empty field should NOT be sent

        $this->postJson(route('forms.answer', $form), $updateData)
            ->assertSuccessful();
    });

    it('clears empty fields when clear_empty_fields_on_update=true for field-matching updates', function (): void {
        $user = $this->actingAsBusinessUser();
        $workspace = $this->createUserWorkspace($user);
        $form = $this->createForm($user, $workspace, [
            'database_fields_update' => ['field_id_for_email'], // Match by email
            'clear_empty_fields_on_update' => true, // ENABLED: do clear empty fields
        ]);

        // Submit initial form
        $initialData = $this->generateFormSubmissionData($form);
        $this->postJson(route('forms.answer', $form), $initialData)
            ->assertSuccessful();

        // Update same record with empty field (should be sent and clear the field)
        $updateData = $this->generateFormSubmissionData($form);
        // Get the first field key to clear it
        $fieldKeys = array_keys($updateData);
        $fieldToClear = $fieldKeys[0];
        $updateData[$fieldToClear] = null; // Empty field SHOULD be sent to clear it

        $this->postJson(route('forms.answer', $form), $updateData)
            ->assertSuccessful();
    });
});
