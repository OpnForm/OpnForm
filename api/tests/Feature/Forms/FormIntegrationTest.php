<?php

use Illuminate\Support\Facades\Http;

it('can CRUD form integration', function (): void {
    $user = $this->actingAsProUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace);

    $data = [
        'status' => 'active',
        'integration_id' => 'email',
        'logic' => null,
        'data' => [
            'send_to' => 'test@test.com',
            'sender_name' => 'OpnForm',
            'subject' => 'New form submission',
            'email_content' => 'Hello there 👋 <br>New form submission received.',
            'include_submission_data' => true,
            'include_hidden_fields_submission_data' => false,
            'reply_to' => null
        ]
    ];

    $response = $this->postJson(route('open.forms.integrations.create', $form), $data)
        ->assertSuccessful()
        ->assertJson([
            'type' => 'success',
            'message' => 'Form Integration was created.'
        ]);

    $this->getJson(route('open.forms.integrations.index', $form))
        ->assertSuccessful()
        ->assertJsonCount(1);

    $this->putJson(route('open.forms.integrations.update', [$form, $response->json('form_integration.id')]), $data)
        ->assertSuccessful()
        ->assertJson([
            'type' => 'success',
            'message' => 'Form Integration was updated.'
        ]);

    $this->deleteJson(route('open.forms.integrations.destroy', [$form, $response->json('form_integration.id')]), $data)
        ->assertSuccessful()
        ->assertJson([
            'type' => 'success',
            'message' => 'Form Integration was deleted.'
        ]);
});

it('prevents updating another form integration via mismatched form and integration ids', function (): void {
    $victim = $this->actingAsProUser();
    $victimWorkspace = $this->createUserWorkspace($victim);
    $victimForm = $this->createForm($victim, $victimWorkspace);

    $victimCreateResponse = $this->postJson(route('open.forms.integrations.create', $victimForm), [
        'status' => 'active',
        'integration_id' => 'webhook',
        'logic' => null,
        'data' => [
            'webhook_url' => 'https://example.com/victim-webhook'
        ]
    ])->assertSuccessful();

    $victimIntegrationId = $victimCreateResponse->json('form_integration.id');

    $attacker = $this->createProUser();
    $this->actingAs($attacker, 'api');
    $attackerWorkspace = $this->createUserWorkspace($attacker);
    $attackerForm = $this->createForm($attacker, $attackerWorkspace);

    $this->putJson(route('open.forms.integrations.update', [$attackerForm, $victimIntegrationId]), [
        'status' => 'active',
        'integration_id' => 'webhook',
        'logic' => null,
        'data' => [
            'webhook_url' => 'https://example.com/attacker-webhook'
        ]
    ])->assertStatus(404);

    $victimIntegration = \App\Models\Integration\FormIntegration::findOrFail((int) $victimIntegrationId);
    expect($victimIntegration->data->webhook_url)->toBe('https://example.com/victim-webhook');
});

it('prevents deleting another form integration via mismatched form and integration ids', function (): void {
    $victim = $this->actingAsProUser();
    $victimWorkspace = $this->createUserWorkspace($victim);
    $victimForm = $this->createForm($victim, $victimWorkspace);

    $victimCreateResponse = $this->postJson(route('open.forms.integrations.create', $victimForm), [
        'status' => 'active',
        'integration_id' => 'webhook',
        'logic' => null,
        'data' => [
            'webhook_url' => 'https://example.com/victim-webhook'
        ]
    ])->assertSuccessful();

    $victimIntegrationId = $victimCreateResponse->json('form_integration.id');

    $attacker = $this->createProUser();
    $this->actingAs($attacker, 'api');
    $attackerWorkspace = $this->createUserWorkspace($attacker);
    $attackerForm = $this->createForm($attacker, $attackerWorkspace);

    $this->deleteJson(route('open.forms.integrations.destroy', [$attackerForm, $victimIntegrationId]))
        ->assertStatus(404);

    $this->assertDatabaseHas('form_integrations', [
        'id' => $victimIntegrationId,
        'form_id' => $victimForm->id
    ]);
});

it('forbids non-admin users from viewing integrations and events', function (): void {
    $owner = $this->actingAsProUser();
    $workspace = $this->createUserWorkspace($owner);
    $form = $this->createForm($owner, $workspace);

    // Create one integration as owner
    $this->postJson(route('open.forms.integrations.create', $form), [
        'status' => 'active',
        'integration_id' => 'email',
        'logic' => null,
        'data' => [
            'send_to' => 'test@test.com',
            'sender_name' => 'OpnForm',
            'subject' => 'Subject',
            'email_content' => 'Content',
            'include_submission_data' => false,
            'include_hidden_fields_submission_data' => false,
            'reply_to' => null
        ]
    ])->assertSuccessful();

    // Attach viewer and try to read
    $viewer = $this->createUser();
    $viewer->workspaces()->sync([$workspace->id => ['role' => 'readonly']], false);
    $this->actingAs($viewer, 'api');

    $this->getJson(route('open.forms.integrations.index', $form))
        ->assertStatus(403);

    // Events require an integration id; fetch as owner first
    $this->actingAs($owner, 'api');
    $integrationId = \App\Models\Integration\FormIntegration::where('form_id', $form->id)->value('id');

    // Now as viewer, events should be forbidden as well
    $this->actingAs($viewer, 'api');
    $this->getJson(route('open.forms.integrations.events', [$form, $integrationId]))
        ->assertStatus(403);
});

it('can create form integration with checkbox logic', function (): void {
    $user = $this->actingAsProUser();
    $workspace = $this->createUserWorkspace($user);
    $form = $this->createForm($user, $workspace, [
        'properties' => [
            [
                'id' => 'checkbox_field',
                'name' => 'Checkbox Field',
                'type' => 'checkbox'
            ],
            [
                'id' => 'text_field',
                'name' => 'Text Field',
                'type' => 'text',
            ],
        ],
    ]);

    $data = [
        'status' => 'active',
        'integration_id' => 'email',
        'logic' => [
            'operatorIdentifier' => 'and',
            'children' => [
                [
                    'identifier' => 'checkbox_field',
                    'value' => [
                        'operator' => 'is_checked',
                        'property_meta' => [
                            'id' => 'checkbox_field',
                            'type' => 'checkbox',
                        ]
                    ],
                ],
            ],
        ],
        'data' => [
            'send_to' => 'test@test.com',
            'sender_name' => 'OpnForm',
            'subject' => 'New form submission with checkbox logic',
            'email_content' => 'Checkbox logic triggered.',
            'include_submission_data' => true,
            'include_hidden_fields_submission_data' => false,
            'reply_to' => null
        ]
    ];

    $this->postJson(route('open.forms.integrations.create', $form), $data)
        ->assertSuccessful()
        ->assertJson([
            'type' => 'success',
            'message' => 'Form Integration was created.'
        ]);
});

describe('Webhook Integration', function (): void {
    it('rejects webhook urls that point to private or metadata addresses', function (): void {
        $user = $this->actingAsProUser();
        $workspace = $this->createUserWorkspace($user);
        $form = $this->createForm($user, $workspace);

        foreach ([
            'http://169.254.169.254/latest/meta-data/',
            'https://169.254.169.254/latest/meta-data/',
            'https://127.0.0.1/webhook',
            'https://localhost/webhook',
            'https://10.0.0.5/webhook',
        ] as $url) {
            $this->postJson(route('open.forms.integrations.create', $form), [
                'status' => 'active',
                'integration_id' => 'webhook',
                'logic' => null,
                'data' => [
                    'webhook_url' => $url,
                ],
            ])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['data.webhook_url']);
        }
    });

    it('revalidates stored webhook urls before dispatching them', function (): void {
        Http::fake();

        $user = $this->actingAsProUser();
        $workspace = $this->createUserWorkspace($user);
        $form = $this->createForm($user, $workspace, [
            'properties' => [
                [
                    'id' => 'name',
                    'name' => 'Name',
                    'type' => 'text',
                    'hidden' => false,
                    'required' => true,
                ],
            ],
        ]);

        $integration = \App\Models\Integration\FormIntegration::factory()
            ->for($form)
            ->create([
                'integration_id' => 'webhook',
                'status' => \App\Models\Integration\FormIntegration::STATUS_ACTIVE,
                'data' => [
                    'webhook_url' => 'https://127.0.0.1/webhook',
                ],
            ]);

        $this->postJson(route('forms.answer', $form->slug), $this->generateFormSubmissionData($form))
            ->assertSuccessful();

        Http::assertNothingSent();
        $this->assertDatabaseHas('form_integrations_events', [
            'integration_id' => $integration->id,
            'status' => \App\Models\Integration\FormIntegrationsEvent::STATUS_ERROR,
        ]);
    });

    it('signs the submission payload for :dataset', function (string $integrationId): void {
        Http::fake([
            'https://example.com/*' => Http::response(['ok' => true], 200),
        ]);

        $user = $this->actingAsProUser();
        $workspace = $this->createUserWorkspace($user);
        $form = $this->createForm($user, $workspace, [
            'properties' => [
                [
                    'id' => 'name',
                    'name' => 'Name',
                    'type' => 'text',
                    'hidden' => false,
                    'required' => true,
                ],
            ],
        ]);

        $this->postJson(route('open.forms.integrations.create', $form), [
            'status' => 'active',
            'integration_id' => $integrationId,
            'logic' => null,
            'data' => [
                'webhook_url' => 'https://example.com/webhook',
                'webhook_secret' => 'whsec_1234567890abcdefghijklmnop',
            ],
        ])->assertSuccessful();

        $submissionData = $this->generateFormSubmissionData($form);

        $this->postJson(route('forms.answer', $form->slug), $submissionData)
            ->assertSuccessful();

        Http::assertSent(function ($request) use ($form, $submissionData, $integrationId): bool {
            $payload = json_decode($request->body(), true);
            $expectedSignature = 'sha256=' . hash_hmac(
                'sha256',
                $request->body(),
                'whsec_1234567890abcdefghijklmnop'
            );

            return $request->url() === 'https://example.com/webhook'
                && $payload['form_id'] === $form->id
                && is_int($payload['submission_id'])
                && ($integrationId === 'webhook'
                    ? $payload['submission']['Name'] === $submissionData['name']
                    : !array_key_exists('submission', $payload) && !array_key_exists('message', $payload))
                && $payload['data']['name']['value'] === $submissionData['name']
                && $request->hasHeader('X-Webhook-Signature', $expectedSignature);
        });
    })->with(['webhook', 'make']);

    it('can create webhook with secret and custom headers', function (): void {
        $user = $this->actingAsProUser();
        $workspace = $this->createUserWorkspace($user);
        $form = $this->createForm($user, $workspace);

        $data = [
            'status' => 'active',
            'integration_id' => 'webhook',
            'logic' => null,
            'data' => [
                'webhook_url' => 'https://example.com/webhook',
                'webhook_secret' => 'whsec_1234567890abcdefghijklmnop',
                'webhook_headers' => [
                    'X-API-Key' => 'my-api-key',
                    'X-Custom-ID' => 'custom-value'
                ]
            ]
        ];

        $response = $this->postJson(route('open.forms.integrations.create', $form), $data)
            ->assertSuccessful()
            ->assertJson([
                'type' => 'success',
                'message' => 'Form Integration was created.'
            ]);

        expect($response->json('form_integration.data.webhook_url'))
            ->toBe('https://example.com/webhook');
        expect($response->json('form_integration.data.webhook_secret'))
            ->toBe('whsec_1234567890abcdefghijklmnop');
        expect($response->json('form_integration.data.webhook_headers'))
            ->toHaveKeys(['X-API-Key', 'X-Custom-ID']);
    });

    it('can create webhook with secret only', function (): void {
        $user = $this->actingAsProUser();
        $workspace = $this->createUserWorkspace($user);
        $form = $this->createForm($user, $workspace);

        $data = [
            'status' => 'active',
            'integration_id' => 'webhook',
            'logic' => null,
            'data' => [
                'webhook_url' => 'https://example.com/webhook',
                'webhook_secret' => 'whsec_verylongsecretstring123456'
            ]
        ];

        $response = $this->postJson(route('open.forms.integrations.create', $form), $data)
            ->assertSuccessful();

        expect($response->json('form_integration.data.webhook_secret'))
            ->toBe('whsec_verylongsecretstring123456');
        expect($response->json('form_integration.data.webhook_headers'))
            ->toBeNull();
    });

    it('can create webhook with headers only', function (): void {
        $user = $this->actingAsProUser();
        $workspace = $this->createUserWorkspace($user);
        $form = $this->createForm($user, $workspace);

        $data = [
            'status' => 'active',
            'integration_id' => 'webhook',
            'logic' => null,
            'data' => [
                'webhook_url' => 'https://example.com/webhook',
                'webhook_headers' => [
                    'X-Event-Type' => 'submission',
                    'X-User-Agent' => 'my-app/1.0'
                ]
            ]
        ];

        $response = $this->postJson(route('open.forms.integrations.create', $form), $data)
            ->assertSuccessful();

        expect($response->json('form_integration.data.webhook_headers'))
            ->toHaveKeys(['X-Event-Type', 'X-User-Agent']);
        expect($response->json('form_integration.data.webhook_secret'))
            ->toBeNull();
    });

    it('can create webhook without secret or headers', function (): void {
        $user = $this->actingAsProUser();
        $workspace = $this->createUserWorkspace($user);
        $form = $this->createForm($user, $workspace);

        $data = [
            'status' => 'active',
            'integration_id' => 'webhook',
            'logic' => null,
            'data' => [
                'webhook_url' => 'https://example.com/webhook'
            ]
        ];

        $response = $this->postJson(route('open.forms.integrations.create', $form), $data)
            ->assertSuccessful();

        expect($response->json('form_integration.data.webhook_url'))
            ->toBe('https://example.com/webhook');
    });

    it('rejects webhook with secret shorter than 12 characters', function (): void {
        $user = $this->actingAsProUser();
        $workspace = $this->createUserWorkspace($user);
        $form = $this->createForm($user, $workspace);

        $data = [
            'status' => 'active',
            'integration_id' => 'webhook',
            'logic' => null,
            'data' => [
                'webhook_url' => 'https://example.com/webhook',
                'webhook_secret' => 'short'
            ]
        ];

        $this->postJson(route('open.forms.integrations.create', $form), $data)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['data.webhook_secret']);
    });

    it('rejects webhook with blocked Authorization header', function (): void {
        $user = $this->actingAsProUser();
        $workspace = $this->createUserWorkspace($user);
        $form = $this->createForm($user, $workspace);

        $data = [
            'status' => 'active',
            'integration_id' => 'webhook',
            'logic' => null,
            'data' => [
                'webhook_url' => 'https://example.com/webhook',
                'webhook_headers' => [
                    'Authorization' => 'Bearer token123'
                ]
            ]
        ];

        $this->postJson(route('open.forms.integrations.create', $form), $data)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['data.webhook_headers']);
    });

    it('rejects webhook with blocked Cookie header', function (): void {
        $user = $this->actingAsProUser();
        $workspace = $this->createUserWorkspace($user);
        $form = $this->createForm($user, $workspace);

        $data = [
            'status' => 'active',
            'integration_id' => 'webhook',
            'logic' => null,
            'data' => [
                'webhook_url' => 'https://example.com/webhook',
                'webhook_headers' => [
                    'Cookie' => 'session=abc123'
                ]
            ]
        ];

        $this->postJson(route('open.forms.integrations.create', $form), $data)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['data.webhook_headers']);
    });

    it('rejects webhook with blocked X-CSRF-Token header (case-insensitive)', function (): void {
        $user = $this->actingAsProUser();
        $workspace = $this->createUserWorkspace($user);
        $form = $this->createForm($user, $workspace);

        $data = [
            'status' => 'active',
            'integration_id' => 'webhook',
            'logic' => null,
            'data' => [
                'webhook_url' => 'https://example.com/webhook',
                'webhook_headers' => [
                    'x-csrf-token' => 'token123'
                ]
            ]
        ];

        $this->postJson(route('open.forms.integrations.create', $form), $data)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['data.webhook_headers']);
    });

    it('rejects webhook with more than 10 custom headers', function (): void {
        $user = $this->actingAsProUser();
        $workspace = $this->createUserWorkspace($user);
        $form = $this->createForm($user, $workspace);

        $tooManyHeaders = [
            'X-Header-1' => 'value1',
            'X-Header-2' => 'value2',
            'X-Header-3' => 'value3',
            'X-Header-4' => 'value4',
            'X-Header-5' => 'value5',
            'X-Header-6' => 'value6',
            'X-Header-7' => 'value7',
            'X-Header-8' => 'value8',
            'X-Header-9' => 'value9',
            'X-Header-10' => 'value10',
            'X-Header-11' => 'value11'
        ];

        $data = [
            'status' => 'active',
            'integration_id' => 'webhook',
            'logic' => null,
            'data' => [
                'webhook_url' => 'https://example.com/webhook',
                'webhook_headers' => $tooManyHeaders
            ]
        ];

        $this->postJson(route('open.forms.integrations.create', $form), $data)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['data.webhook_headers']);
    });

    it('rejects webhook with header name exceeding 255 characters', function (): void {
        $user = $this->actingAsProUser();
        $workspace = $this->createUserWorkspace($user);
        $form = $this->createForm($user, $workspace);

        $longHeaderName = str_repeat('X', 256);

        $data = [
            'status' => 'active',
            'integration_id' => 'webhook',
            'logic' => null,
            'data' => [
                'webhook_url' => 'https://example.com/webhook',
                'webhook_headers' => [
                    $longHeaderName => 'value'
                ]
            ]
        ];

        $this->postJson(route('open.forms.integrations.create', $form), $data)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['data.webhook_headers']);
    });

    it('rejects webhook with header value exceeding 255 characters', function (): void {
        $user = $this->actingAsProUser();
        $workspace = $this->createUserWorkspace($user);
        $form = $this->createForm($user, $workspace);

        $longHeaderValue = str_repeat('x', 256);

        $data = [
            'status' => 'active',
            'integration_id' => 'webhook',
            'logic' => null,
            'data' => [
                'webhook_url' => 'https://example.com/webhook',
                'webhook_headers' => [
                    'X-API-Key' => $longHeaderValue
                ]
            ]
        ];

        $this->postJson(route('open.forms.integrations.create', $form), $data)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['data.webhook_headers']);
    });

    it('can update webhook to rotate secret', function (): void {
        $user = $this->actingAsProUser();
        $workspace = $this->createUserWorkspace($user);
        $form = $this->createForm($user, $workspace);

        // Create webhook with initial secret
        $createData = [
            'status' => 'active',
            'integration_id' => 'webhook',
            'logic' => null,
            'data' => [
                'webhook_url' => 'https://example.com/webhook',
                'webhook_secret' => 'whsec_oldsecret1234567890abc'
            ]
        ];

        $createResponse = $this->postJson(route('open.forms.integrations.create', $form), $createData)
            ->assertSuccessful();

        $integrationId = $createResponse->json('form_integration.id');

        // Update with new secret
        $updateData = [
            'status' => 'active',
            'integration_id' => 'webhook',
            'logic' => null,
            'data' => [
                'webhook_url' => 'https://example.com/webhook',
                'webhook_secret' => 'whsec_newsecret1234567890xyz'
            ]
        ];

        $updateResponse = $this->putJson(route('open.forms.integrations.update', [$form, $integrationId]), $updateData)
            ->assertSuccessful();

        expect($updateResponse->json('form_integration.data.webhook_secret'))
            ->toBe('whsec_newsecret1234567890xyz');
    });

    it('can update webhook headers', function (): void {
        $user = $this->actingAsProUser();
        $workspace = $this->createUserWorkspace($user);
        $form = $this->createForm($user, $workspace);

        // Create webhook with initial headers
        $createData = [
            'status' => 'active',
            'integration_id' => 'webhook',
            'logic' => null,
            'data' => [
                'webhook_url' => 'https://example.com/webhook',
                'webhook_headers' => [
                    'X-API-Key' => 'old-key'
                ]
            ]
        ];

        $createResponse = $this->postJson(route('open.forms.integrations.create', $form), $createData)
            ->assertSuccessful();

        $integrationId = $createResponse->json('form_integration.id');

        // Update with new headers
        $updateData = [
            'status' => 'active',
            'integration_id' => 'webhook',
            'logic' => null,
            'data' => [
                'webhook_url' => 'https://example.com/webhook',
                'webhook_headers' => [
                    'X-API-Key' => 'new-key',
                    'X-Request-ID' => 'req-123'
                ]
            ]
        ];

        $updateResponse = $this->putJson(route('open.forms.integrations.update', [$form, $integrationId]), $updateData)
            ->assertSuccessful();

        $headers = $updateResponse->json('form_integration.data.webhook_headers');
        expect($headers['X-API-Key'])->toBe('new-key');
        expect($headers['X-Request-ID'])->toBe('req-123');
    });

    it('rejects oauth provider from outside form workspace', function (): void {
        $attacker = $this->actingAsProUser();
        $attackerWorkspace = $this->createUserWorkspace($attacker);
        $attackerForm = $this->createForm($attacker, $attackerWorkspace);

        $victim = $this->createProUser();
        $victimProvider = \App\Models\OAuthProvider::factory()->create([
            'user_id' => $victim->id,
            'provider' => 'telegram'
        ]);

        $this->postJson(route('open.forms.integrations.create', $attackerForm), [
            'status' => 'active',
            'integration_id' => 'telegram',
            'oauth_id' => $victimProvider->id,
            'logic' => null,
            'data' => [
                'include_submission_data' => true,
                'include_hidden_fields_submission_data' => false,
                'link_open_form' => true,
                'link_edit_form' => true,
                'views_submissions_count' => true,
                'link_edit_submission' => true
            ]
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['oauth_id']);
    });
});
