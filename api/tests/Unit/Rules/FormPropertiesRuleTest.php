<?php

use App\Rules\FormPropertiesRule;
use Tests\TestCase;

uses(TestCase::class);

describe('FormPropertiesRule', function (): void {
    it('returns field-local errors for malformed core values without throwing', function (): void {
        $validator = validator([
            'properties' => [[
                'id' => 123,
                'name' => ['Not', 'text'],
                'type' => ['text'],
            ]],
        ], [
            'properties' => ['array', new FormPropertiesRule()],
        ]);

        expect($validator->passes())->toBeFalse()
            ->and($validator->errors()->first('properties.0.id'))->toContain('must be a string')
            ->and($validator->errors()->first('properties.0.name'))->toContain('must be a string')
            ->and($validator->errors()->first('properties.0.type'))->toContain('must be a string');
    });

    it('rejects unsupported field types on the exact field path', function (): void {
        $validator = validator([
            'properties' => [[
                'id' => 'unknown',
                'name' => 'Unknown',
                'type' => 'invented_field_type',
            ]],
        ], [
            'properties' => ['array', new FormPropertiesRule()],
        ]);

        expect($validator->passes())->toBeFalse()
            ->and($validator->errors()->first('properties.0.type'))->toContain('not supported');
    });

    it('returns localized errors instead of throwing for malformed payment neighbours and values', function (): void {
        $validator = validator([
            'properties' => [
                'not-a-property',
                [
                    'id' => 'payment',
                    'name' => 'Payment',
                    'type' => 'payment',
                    'amount' => 10,
                    'currency' => ['EUR'],
                    'stripe_account_id' => ['invalid'],
                ],
            ],
        ], [
            'properties' => ['array', new FormPropertiesRule()],
        ]);

        expect($validator->passes())->toBeFalse()
            ->and($validator->errors()->first('properties.0'))->toContain('must be an array')
            ->and($validator->errors()->first('properties.1.currency'))->toContain('valid currency');
    });

    it('rejects malformed nested image values without PHP warnings', function (): void {
        $validator = validator([
            'properties' => [[
                'id' => 'photo',
                'name' => 'Photo',
                'type' => 'text',
                'image' => ['focal_point' => 'center', 'brightness' => ['bright']],
            ]],
        ], [
            'properties' => ['array', new FormPropertiesRule()],
        ]);

        expect($validator->passes())->toBeFalse()
            ->and($validator->errors()->first('properties.0.image.focal_point'))->toContain('must be an object')
            ->and($validator->errors()->first('properties.0.image.brightness'))->toContain('must be an integer');
    });

    describe('basic validation', function (): void {
        it('passes with valid properties', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'title',
                        'name' => 'Title',
                        'type' => 'text',
                    ],
                    [
                        'id' => 'email',
                        'name' => 'Email',
                        'type' => 'email',
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeTrue();
        });

        it('fails when properties is not an array', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => 'not-an-array',
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeFalse();
        });

        it('fails when a property is not an array', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    'not-an-array',
                    [
                        'id' => 'title',
                        'name' => 'Title',
                        'type' => 'text',
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeFalse();
            expect($validator->errors()->has('properties.0'))->toBeTrue();
        });

        it('handles empty properties array per Laravel required rule', function (): void {
            // Note: Laravel's 'required' rule considers empty arrays as failing validation
            // This is expected behavior - forms should have at least one property
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            // Empty array fails 'required' validation in Laravel
            expect($validator->passes())->toBeFalse();
        });
    });

    describe('core property validation', function (): void {
        it('counts multibyte field names as characters rather than bytes', function (): void {
            $validator = $this->app['validator']->make(
                ['properties' => [[
                    'id' => 'multibyte-name',
                    'name' => str_repeat('é', 500),
                    'type' => 'text',
                ]]],
                ['properties' => [new FormPropertiesRule()]],
            );

            expect($validator->passes())->toBeTrue();
        });

        it('fails when id is missing', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'name' => 'Title',
                        'type' => 'text',
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeFalse();
            expect($validator->errors()->has('properties.0.id'))->toBeTrue();
        });

        it('fails when name is missing', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'title',
                        'type' => 'text',
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeFalse();
            expect($validator->errors()->has('properties.0.name'))->toBeTrue();
        });

        it('fails when type is missing', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'title',
                        'name' => 'Title',
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeFalse();
            expect($validator->errors()->has('properties.0.type'))->toBeTrue();
        });

        it('collects multiple missing field errors', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        // Missing all required fields
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeFalse();
            expect($validator->errors()->has('properties.0.id'))->toBeTrue();
            expect($validator->errors()->has('properties.0.name'))->toBeTrue();
            expect($validator->errors()->has('properties.0.type'))->toBeTrue();
        });

        it('validates width enum values', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'title',
                        'name' => 'Title',
                        'type' => 'text',
                        'width' => 'invalid-width',
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeFalse();
            expect($validator->errors()->has('properties.0.width'))->toBeTrue();
        });

        it('passes with valid width value', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'title',
                        'name' => 'Title',
                        'type' => 'text',
                        'width' => '1/2',
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeTrue();
        });

        it('validates help_position enum values', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'title',
                        'name' => 'Title',
                        'type' => 'text',
                        'help_position' => 'invalid',
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeFalse();
            expect($validator->errors()->has('properties.0.help_position'))->toBeTrue();
        });

        it('validates boolean fields accept valid boolean-like values', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'title',
                        'name' => 'Title',
                        'type' => 'text',
                        'hidden' => true,
                        'required' => false,
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeTrue();
        });
    });

    describe('image validation', function (): void {
        it('validates image URL format', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'title',
                        'name' => 'Title',
                        'type' => 'text',
                        'image' => [
                            'url' => 'not-a-valid-url',
                        ],
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeFalse();
            expect($validator->errors()->has('properties.0.image.url'))->toBeTrue();
        });

        it('passes with valid image URL', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'title',
                        'name' => 'Title',
                        'type' => 'text',
                        'image' => [
                            'url' => 'https://example.com/image.png',
                            'alt' => 'Example image',
                            'layout' => 'between',
                        ],
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeTrue();
        });

        it('validates image layout enum', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'title',
                        'name' => 'Title',
                        'type' => 'text',
                        'image' => [
                            'layout' => 'invalid-layout',
                        ],
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeFalse();
            expect($validator->errors()->has('properties.0.image.layout'))->toBeTrue();
        });

        it('validates focal point values are between 0 and 100', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'title',
                        'name' => 'Title',
                        'type' => 'text',
                        'image' => [
                            'focal_point' => [
                                'x' => 150,
                                'y' => 50,
                            ],
                        ],
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeFalse();
            expect($validator->errors()->has('properties.0.image.focal_point.x'))->toBeTrue();
        });
    });

    describe('type-specific validation', function (): void {
        it('validates text field max_char_limit must be integer', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'text',
                        'name' => 'Text Field',
                        'type' => 'text',
                        'max_char_limit' => 'not-an-integer',
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeFalse();
            expect($validator->errors()->has('properties.0.max_char_limit'))->toBeTrue();
        });

        it('validates text field max_char_limit minimum value', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'text',
                        'name' => 'Text Field',
                        'type' => 'text',
                        'max_char_limit' => 0,
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeFalse();
            expect($validator->errors()->has('properties.0.max_char_limit'))->toBeTrue();
        });

        it('passes with valid text field configuration', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'text',
                        'name' => 'Text Field',
                        'type' => 'text',
                        'max_char_limit' => 100,
                        'multi_lines' => true,
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeTrue();
        });

        it('validates date field boolean options', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'date',
                        'name' => 'Date Field',
                        'type' => 'date',
                        'with_time' => true,
                        'date_range' => false,
                        'prefill_today' => true,
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeTrue();
        });

        it('validates select field min_selection must be at least 0', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'select',
                        'name' => 'Select Field',
                        'type' => 'select',
                        'min_selection' => -1,
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeFalse();
            expect($validator->errors()->has('properties.0.min_selection'))->toBeTrue();
        });

        it('validates files max_file_size must be at least 1', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'files',
                        'name' => 'Files Field',
                        'type' => 'files',
                        'max_file_size' => 0.5,
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeFalse();
            expect($validator->errors()->has('properties.0.max_file_size'))->toBeTrue();
        });
    });

    describe('layout blocks', function (): void {
        it('passes for layout blocks with minimal fields', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'text-block',
                        'name' => 'Text Block',
                        'type' => 'nf-text',
                    ],
                    [
                        'id' => 'divider',
                        'name' => 'Divider',
                        'type' => 'nf-divider',
                    ],
                    [
                        'id' => 'page-break',
                        'name' => 'Page Break',
                        'type' => 'nf-page-break',
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeTrue();
        });
    });

    describe('multiple properties validation', function (): void {
        it('validates all properties and collects errors from each', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'title',
                        // Missing name
                        'type' => 'text',
                    ],
                    [
                        'id' => 'email',
                        'name' => 'Email',
                        // Missing type
                    ],
                    [
                        'id' => 'text',
                        'name' => 'Text',
                        'type' => 'text',
                        'width' => 'invalid',
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeFalse();
            expect($validator->errors()->has('properties.0.name'))->toBeTrue();
            expect($validator->errors()->has('properties.1.type'))->toBeTrue();
            expect($validator->errors()->has('properties.2.width'))->toBeTrue();
        });

        it('passes with multiple valid properties of different types', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'title',
                        'name' => 'Title',
                        'type' => 'text',
                    ],
                    [
                        'id' => 'text',
                        'name' => 'Description',
                        'type' => 'text',
                        'multi_lines' => true,
                        'max_char_limit' => 500,
                    ],
                    [
                        'id' => 'date',
                        'name' => 'Due Date',
                        'type' => 'date',
                        'with_time' => true,
                    ],
                    [
                        'id' => 'select',
                        'name' => 'Priority',
                        'type' => 'select',
                        'allow_creation' => false,
                        'select' => [
                            'options' => [
                                ['name' => 'High'],
                            ],
                        ],
                    ],
                    [
                        'id' => 'divider',
                        'name' => 'Divider',
                        'type' => 'nf-divider',
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeTrue();
        });
    });

    describe('logic validation integration', function (): void {
        it('resolves forward references and refreshes field and variable metadata on each validation', function (): void {
            $rule = new FormPropertiesRule();
            $condition = [
                'identifier' => 'start',
                'value' => [
                    'operator' => 'on_or_after',
                    'property_meta' => ['id' => 'start', 'type' => 'date'],
                    'value' => '<span mention-field-id="cv_date">Deadline</span>',
                ],
            ];
            $data = [
                'properties' => [
                    ['id' => 'first', 'name' => 'First', 'type' => 'text', 'logic' => [
                        'conditions' => $condition, 'actions' => ['hide-block'],
                    ]],
                    ['id' => 'second', 'name' => 'Second', 'type' => 'text', 'validation' => [
                        'error_conditions' => ['conditions' => $condition],
                    ]],
                    ['id' => 'start', 'name' => 'Start', 'type' => 'date'],
                ],
                'computed_variables' => [['id' => 'cv_date', 'result_type' => 'text']],
            ];
            expect(validator($data, ['properties' => [$rule]])->errors()->toArray())->toBe([]);

            $data['properties'][2]['type'] = 'text';
            $data['computed_variables'][0]['result_type'] = 'number';
            $errors = validator($data, ['properties' => [$rule]])->errors();
            expect($errors->has('properties.0.logic.conditions.value.property_meta.type'))->toBeTrue()
                ->and($errors->has('properties.0.logic.conditions.value.value'))->toBeTrue()
                ->and($errors->has('properties.1.validation.error_conditions.conditions.value.value'))->toBeTrue();
        });

        it('validates logic conditions through the rule', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'source',
                        'name' => 'Source',
                        'type' => 'text',
                    ],
                    [
                        'id' => 'title',
                        'name' => 'Title',
                        'type' => 'text',
                        'hidden' => false,
                        'required' => false,
                        'logic' => [
                            'conditions' => [
                                'operatorIdentifier' => 'and',
                                'children' => [
                                    [
                                        'identifier' => 'source',
                                        'value' => [
                                            'operator' => 'equals',
                                            'property_meta' => [
                                                'id' => 'source',
                                                'type' => 'text',
                                            ],
                                            'value' => 'TEST',
                                        ],
                                    ],
                                ],
                            ],
                            'actions' => ['hide-block'],
                        ],
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeTrue();
        });

        it('fails with invalid logic actions', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'source',
                        'name' => 'Source',
                        'type' => 'text',
                    ],
                    [
                        'id' => 'text',
                        'name' => 'Custom Text',
                        'type' => 'nf-text',
                        'logic' => [
                            'conditions' => [
                                'operatorIdentifier' => 'and',
                                'children' => [
                                    [
                                        'identifier' => 'title',
                                        'value' => [
                                            'operator' => 'equals',
                                            'property_meta' => [
                                                'id' => 'source',
                                                'type' => 'text',
                                            ],
                                            'value' => 'TEST',
                                        ],
                                    ],
                                ],
                            ],
                            'actions' => ['require-answer'], // Invalid for layout blocks
                        ],
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeFalse();
            expect($validator->errors()->has('properties.1.logic.actions.0'))->toBeTrue();
        });
    });

    describe('number formatting validation', function (): void {
        it('passes with valid number formatting properties', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'budget',
                        'name' => 'Budget',
                        'type' => 'number',
                        'number_format' => 'us_dollar',
                        'number_decimal_separator' => '.',
                        'number_thousands_separator' => ',',
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeTrue();
        });

        it('passes when number fields omit formatting properties', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'budget',
                        'name' => 'Budget',
                        'type' => 'number',
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeTrue();
        });

        it('fails with invalid number format preset', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'budget',
                        'name' => 'Budget',
                        'type' => 'number',
                        'number_format' => 'invalid_format',
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeFalse();
            expect($validator->errors()->has('properties.0.number_format'))->toBeTrue();
        });

        it('fails when custom prefix exceeds max length', function (): void {
            $rules = [
                'properties' => ['required', 'array', new FormPropertiesRule()],
            ];

            $data = [
                'properties' => [
                    [
                        'id' => 'budget',
                        'name' => 'Budget',
                        'type' => 'number',
                        'number_format' => 'custom',
                        'number_prefix' => str_repeat('a', 11),
                    ],
                ],
            ];

            $validator = $this->app['validator']->make($data, $rules);
            expect($validator->passes())->toBeFalse();
            expect($validator->errors()->has('properties.0.number_prefix'))->toBeTrue();
        });
    });
});
