<?php

use App\Mcp\Resources\FormDefinitionSchemaResource;
use App\Mcp\Resources\FormFieldCatalogResource;
use App\Mcp\Servers\OpnFormServer;
use App\Mcp\Tools\ValidateFormDefinitionTool;
use App\Service\Forms\AgentFormDefinition;
use Illuminate\Testing\Fluent\AssertableJson;
use Illuminate\Support\Facades\RateLimiter;

it('exposes the OpnForm MCP endpoint and initializes the protocol', function (): void {
    $response = $this->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
        'params' => [
            'protocolVersion' => '2025-06-18',
            'capabilities' => [],
            'clientInfo' => [
                'name' => 'OpnForm test client',
                'version' => '1.0.0',
            ],
        ],
    ], [
        'Accept' => 'application/json, text/event-stream',
    ]);

    $response->assertOk()
        ->assertJsonPath('result.serverInfo.name', 'OpnForm')
        ->assertJsonPath('result.serverInfo.version', '1.0.0')
        ->assertJsonPath('result.protocolVersion', '2025-06-18')
        ->assertJsonPath('result.instructions', function (string $instructions): bool {
            $discoveryInstructions = substr($instructions, 0, 1024);

            return str_contains($discoveryInstructions, 'natural request to create a form as a guest workflow')
                && str_contains($discoveryInstructions, 'Create and patch are data-only')
                && str_contains($discoveryInstructions, 'preview_form_draft exactly once')
                && str_contains($discoveryInstructions, 'Use sanitized HTML, never Markdown')
                && str_contains($discoveryInstructions, 'respondent-facing label in sentence case')
                && str_contains($discoveryInstructions, 'Correct relevant quality_warnings before persistence')
                && str_contains($discoveryInstructions, 'OAuth is only for saving or managing account forms');
        });
});

it('advertises explicit safety annotations for every MCP tool', function (): void {
    $response = $this->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/list',
        'params' => [],
    ], [
        'Accept' => 'application/json, text/event-stream',
    ])->assertOk();

    $actual = collect($response->json('result.tools'))
        ->mapWithKeys(fn (array $tool): array => [
            $tool['name'] => collect($tool['annotations'])->only([
                'readOnlyHint',
                'destructiveHint',
                'openWorldHint',
            ])->all(),
        ])
        ->sortKeys()
        ->all();

    $readOnly = [
        'get_account_context',
        'get_form',
        'get_form_draft',
        'get_submission',
        'get_submission_export',
        'get_submission_stats',
        'get_workspace',
        'list_forms',
        'list_submissions',
        'list_workspaces',
        'preview_form_draft',
        'validate_form_definition',
    ];
    $writes = [
        'create_form_draft',
        'create_form_in_account',
        'export_submissions',
        'open_form_draft_in_editor',
    ];
    $destructivePrivateWrites = [
        'patch_form_draft',
        'restore_form_draft_version',
    ];
    $destructiveOpenWorldWrites = [
        'trash_form',
        'update_form',
    ];

    $expected = collect($readOnly)
        ->mapWithKeys(fn (string $name): array => [$name => [
            'readOnlyHint' => true,
            'destructiveHint' => false,
            'openWorldHint' => false,
        ]])
        ->merge(collect($writes)->mapWithKeys(fn (string $name): array => [$name => [
            'readOnlyHint' => false,
            'destructiveHint' => false,
            'openWorldHint' => false,
        ]]))
        ->merge(collect($destructivePrivateWrites)->mapWithKeys(fn (string $name): array => [$name => [
            'readOnlyHint' => false,
            'destructiveHint' => true,
            'openWorldHint' => false,
        ]]))
        ->merge(collect($destructiveOpenWorldWrites)->mapWithKeys(fn (string $name): array => [$name => [
            'readOnlyHint' => false,
            'destructiveHint' => true,
            'openWorldHint' => true,
        ]]))
        ->put('publish_form', [
            'readOnlyHint' => false,
            'destructiveHint' => false,
            'openWorldHint' => true,
        ])
        ->sortKeys()
        ->all();

    expect($actual)->toBe($expected);
});

it('publishes an output schema for every MCP tool', function (): void {
    $response = $this->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/list',
        'params' => [],
    ], [
        'Accept' => 'application/json, text/event-stream',
    ])->assertOk();

    foreach ($response->json('result.tools') as $tool) {
        expect($tool['outputSchema'] ?? null)
            ->toBeArray("Tool [{$tool['name']}] must declare an output schema.")
            ->and($tool['outputSchema']['type'] ?? null)->toBe('object')
            ->and($tool['outputSchema']['properties'] ?? null)->toBeArray()
            ->not->toBeEmpty();
    }
});

it('mirrors every tool auth policy in metadata for ChatGPT compatibility', function (): void {
    $response = $this->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/list',
        'params' => [],
    ], [
        'Accept' => 'application/json, text/event-stream',
    ])->assertOk();

    foreach ($response->json('result.tools') as $tool) {
        expect($tool['_meta']['securitySchemes'] ?? null)
            ->toBe($tool['securitySchemes'] ?? null, "Tool [{$tool['name']}] must mirror securitySchemes in _meta.");
    }
});

it('registers a permissive dedicated rate limiter for MCP traffic', function (): void {
    $limits = RateLimiter::limiter('mcp')(request());

    expect($limits)->toHaveCount(2)
        ->and($limits[0]->maxAttempts)->toBe(120)
        ->and($limits[1]->maxAttempts)->toBe(3000);
});

it('publishes the versioned form definition schema', function (): void {
    OpnFormServer::resource(FormDefinitionSchemaResource::class)
        ->assertOk()
        ->assertSee('agent-form-definition/v1.json')
        ->assertSee('schema_version')
        ->assertSee('properties')
        ->assertSee('computedVariable')
        ->assertSee('displayLogic')
        ->assertSee('property_meta')
        ->assertSee('Respondent-facing label')
        ->assertSee('sanitized HTML fragment')
        ->assertSee('never Markdown');
});

it('keeps every normalized top-level key represented in the published schema', function (): void {
    $definition = app(AgentFormDefinition::class);
    $normalized = $definition->normalizeAndValidate([
        'title' => 'Schema coverage',
        'properties' => [
            ['name' => 'Name', 'type' => 'text'],
        ],
    ]);

    expect(array_diff(array_keys($normalized), array_keys($definition->jsonSchema()['properties'])))->toBe([]);
});

it('publishes the canonical form field catalog', function (): void {
    OpnFormServer::resource(FormFieldCatalogResource::class)
        ->assertOk()
        ->assertSee('input_types')
        ->assertSee('nf-page-break')
        ->assertSee('payment')
        ->assertSee('presentation_modes')
        ->assertSee('focused')
        ->assertSee('authoring_guidelines')
        ->assertSee('polished respondent-facing form')
        ->assertSee('sentence case')
        ->assertSee('natural words and spaces')
        ->assertSee('sanitized HTML')
        ->assertSee('never Markdown')
        ->assertSee('block_media')
        ->assertSee('trycloudflare.com')
        ->assertSee('save');
});

it('returns authoring quality warnings with their persistence severity', function (): void {
    OpnFormServer::tool(ValidateFormDefinitionTool::class, [
        'definition' => [
            'title' => 'Contact form',
            'properties' => [
                ['name' => 'name', 'type' => 'text'],
                ['name' => 'email', 'type' => 'email'],
                ['name' => 'message', 'type' => 'text'],
            ],
        ],
    ])
        ->assertOk()
        ->assertStructuredContent(
            fn (AssertableJson $json): AssertableJson => $json
                ->where('valid', true)
                ->where('schema_version', 1)
                ->has('definition')
                ->has(
                    'quality_warnings',
                    fn (AssertableJson $warnings): AssertableJson => $warnings
                        ->each(
                            fn (AssertableJson $warning): AssertableJson => $warning
                                ->hasAll(['code', 'message', 'path', 'blocking'])
                        )
                )
        );
});

it('requires public durable HTTPS URLs for agent-provided media', function (): void {
    $definition = app(AgentFormDefinition::class);

    expect(fn (): array => $definition->normalizeAndValidate([
        'title' => 'Unsafe media',
        'cover_picture' => 'http://127.0.0.1/cover.png',
        'properties' => [
            ['name' => 'Name', 'type' => 'text'],
        ],
    ]))->toThrow(\Illuminate\Validation\ValidationException::class);

    $validated = $definition->normalizeAndValidate([
        'title' => 'Safe media',
        'cover_picture' => 'https://cdn.example.com/cover.png',
        'logo_picture' => 'https://cdn.example.com/logo.png',
        'properties' => [
            ['name' => 'Name', 'type' => 'text'],
        ],
    ]);

    expect($validated['cover_picture'])->toBe('https://cdn.example.com/cover.png')
        ->and($validated['logo_picture'])->toBe('https://cdn.example.com/logo.png');
});

it('documents block media in the published form definition schema', function (): void {
    $schema = app(AgentFormDefinition::class)->jsonSchema();

    expect($schema['$defs']['block']['properties']['image']['$ref'])
        ->toBe('#/$defs/blockImage')
        ->and($schema['$defs']['blockImage'])->not->toHaveKey('required')
        ->and($schema['$defs']['blockImage']['properties']['url']['type'])->toBe(['string', 'null'])
        ->and($schema['$defs']['blockImage']['properties']['layout']['enum'])
        ->toContain('right-split', 'background');
});

it('documents computed variables and recursive display logic in the published resources', function (): void {
    $schema = app(AgentFormDefinition::class)->jsonSchema();
    $catalog = \App\Service\Forms\AgentFormFieldCatalog::reference();

    expect($schema['properties']['computed_variables']['items']['$ref'])
        ->toBe('#/$defs/computedVariable')
        ->and($schema['$defs']['computedVariable']['required'])
        ->toBe(['id', 'name', 'formula'])
        ->and($schema['$defs']['computedVariable']['properties']['id']['pattern'])
        ->toBe('^cv_')
        ->and($schema['$defs']['block']['properties']['logic']['anyOf'][0]['$ref'])
        ->toBe('#/$defs/displayLogic')
        ->and($schema['$defs']['logicConditionGroup']['properties']['children']['items']['$ref'])
        ->toBe('#/$defs/logicCondition')
        ->and($schema['$defs']['logicConditionValue']['properties']['property_meta']['properties']['type']['enum'])
        ->toContain('number', 'computed')
        ->and($schema['$defs']['logicConditionValue']['properties']['operator']['enum'])
        ->toContain('greater_than', 'contains', 'is_empty')
        ->and($catalog['computed_variables']['example']['formula'])
        ->toBe('{budget} * 1.2')
        ->and($catalog['display_logic']['operators_by_reference_type']['computed'])
        ->toContain('greater_than', 'equals')
        ->and($catalog['display_logic']['example']['conditions']['children'][0]['value']['property_meta'])
        ->toBe(['id' => 'cv_priority_score', 'type' => 'computed']);
});

it('applies the public media URL policy to block images', function (): void {
    $definition = app(AgentFormDefinition::class);

    expect(fn (): array => $definition->normalizeAndValidate([
        'title' => 'Unsafe block image',
        'properties' => [
            [
                'name' => 'Introduction',
                'type' => 'nf-text',
                'content' => '<p>Welcome</p>',
                'image' => ['url' => 'https://draft.trycloudflare.com/image.png'],
            ],
        ],
    ]))->toThrow(\Illuminate\Validation\ValidationException::class);

    $validated = $definition->normalizeAndValidate([
        'title' => 'Safe block image',
        'properties' => [
            [
                'name' => 'Introduction',
                'type' => 'nf-text',
                'content' => '<p>Welcome</p>',
                'image' => ['url' => 'https://cdn.example.com/image.png'],
            ],
        ],
    ]);

    expect($validated['properties'][0]['image']['url'])->toBe('https://cdn.example.com/image.png');
});
it('normalizes and validates a form definition without persistence', function (): void {
    OpnFormServer::tool(ValidateFormDefinitionTool::class, [
        'definition' => [
            'title' => '  Customer intake  ',
            'properties' => [
                [
                    'name' => '<b>Full name</b>',
                    'type' => 'text',
                    'help' => '<script>alert(1)</script><p>Legal name</p>',
                ],
                [
                    'name' => 'Plan',
                    'type' => 'radio',
                    'select' => [
                        'options' => [
                            ['name' => 'Basic'],
                            ['name' => 'Pro'],
                        ],
                    ],
                ],
            ],
        ],
    ])->assertOk()
        ->assertStructuredContent(function (AssertableJson $json): void {
            $json->where('valid', true)
                ->where('schema_version', 1)
                ->where('definition.title', 'Customer intake')
                ->where('definition.visibility', 'draft')
                ->where('definition.properties.0.name', 'Full name')
                ->where('definition.properties.0.hidden', false)
                ->where('definition.properties.1.type', 'select')
                ->where('definition.properties.1.without_dropdown', true)
                ->where('definition.properties.1.select.options.0.id', 'Basic')
                ->has('definition.properties.0.id')
                ->etc();
        });

    $this->assertDatabaseCount('forms', 0);
});

it('rejects unknown field types and top-level keys', function (): void {
    OpnFormServer::tool(ValidateFormDefinitionTool::class, [
        'definition' => [
            'title' => 'Invalid form',
            'surprise' => true,
            'properties' => [
                ['name' => 'Unknown', 'type' => 'not-a-field'],
            ],
        ],
    ])->assertHasErrors();
});

it('applies the same custom CSS and settings validation as the form API', function (): void {
    $definition = [
        'title' => 'Unsafe customization',
        'properties' => [
            ['name' => 'Name', 'type' => 'text'],
        ],
    ];

    OpnFormServer::tool(ValidateFormDefinitionTool::class, [
        'definition' => array_merge($definition, [
            'custom_css' => '</style><script>alert(1)</script>',
        ]),
    ])->assertHasErrors(['valid CSS']);

    OpnFormServer::tool(ValidateFormDefinitionTool::class, [
        'definition' => array_merge($definition, [
            'settings' => ['auto_next' => 'yes'],
        ]),
    ])->assertHasErrors(['true or false']);

    OpnFormServer::tool(ValidateFormDefinitionTool::class, [
        'definition' => array_merge($definition, [
            'custom_css' => '.form-root { color: #2563eb; }',
            'settings' => ['auto_next' => true],
        ]),
    ])->assertOk();
});

it('rejects unsupported schema versions', function (): void {
    OpnFormServer::tool(ValidateFormDefinitionTool::class, [
        'definition' => [
            'schema_version' => 99,
            'title' => 'Future form',
            'properties' => [
                ['name' => 'Name', 'type' => 'text'],
            ],
        ],
    ])->assertHasErrors(['Unsupported schema version']);
});
