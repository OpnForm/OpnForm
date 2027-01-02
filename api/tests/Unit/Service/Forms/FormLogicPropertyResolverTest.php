<?php

use App\Models\Forms\Form;
use App\Service\Forms\FormLogicPropertyResolver;

it('bounds property decodes across required and hidden checks', function (string $type, int $expectedDecodes): void {
    $form = new class () extends Form {
        public int $propertyDecodes = 0;

        public function fromJson($value, $asObject = false): mixed
        {
            if ($value === $this->attributes['properties']) {
                $this->propertyDecodes++;
            }

            return parent::fromJson($value, $asObject);
        }
    };
    $source = ['id' => 'source', 'type' => $type];
    $fields = [];
    for ($i = 0; $i < 20; $i++) {
        $fields[] = [
            'id' => 'field-'.$i, 'type' => 'text', 'required' => true,
            'logic' => [
                'conditions' => ['value' => ['property_meta' => $source, 'operator' => 'equals', 'value' => '2026-12-24']],
                'actions' => ['hide-block'],
            ],
        ];
    }
    $form->properties = [$source, ...$fields];
    $data = ['source' => '2026-12-24'];

    foreach ($fields as $field) {
        expect(FormLogicPropertyResolver::isRequired($field, $data, $form))->toBeFalse();
        expect(FormLogicPropertyResolver::isHidden($field, $data, $form))->toBeTrue();
    }

    expect($form->propertyDecodes)->toBe($expectedDecodes);
})->with([
    'no date comparison' => ['text', 0],
    'repeated date comparisons' => ['date', 1],
]);

it('can validate form logic property resolver', function ($property, $formData, $expectedResult): void {
    $isRequired = FormLogicPropertyResolver::isRequired($property, $formData);
    expect($isRequired)->toBe($expectedResult);
})->with([
    [
        [
            'id' => 'title',
            'name' => 'Name',
            'type' => 'text',
            'hidden' => false,
            'required' => true,
            'logic' => [
                'conditions' => [
                    'operatorIdentifier' => 'and',
                    'children' => [
                        [
                            'identifier' => 'user',
                            'value' => [
                                'operator' => 'is_not_empty',
                                'property_meta' => [
                                    'id' => '93ea3198-353f-440b-8dc9-2ac9a7bee124',
                                    'type' => 'select',
                                ],
                                'value' => true,
                            ],
                        ],
                    ],
                ],
                'actions' => ['make-it-optional'],
            ],
        ],
        ['93ea3198-353f-440b-8dc9-2ac9a7bee124' => ['One']],
        false,
    ],
    [
        [
            'id' => 'title',
            'name' => 'Name',
            'type' => 'text',
            'hidden' => false,
            'required' => true,
            'logic' => [
                'conditions' => [
                    'operatorIdentifier' => 'and',
                    'children' => [
                        [
                            'identifier' => 'user',
                            'value' => [
                                'operator' => 'is_not_empty',
                                'property_meta' => [
                                    'id' => '93ea3198-353f-440b-8dc9-2ac9a7bee124',
                                    'type' => 'select',
                                ],
                                'value' => true,
                            ],
                        ],
                    ],
                ],
                'actions' => ['make-it-optional'],
            ],
        ],
        ['93ea3198-353f-440b-8dc9-2ac9a7bee124' => []],
        true,
    ],
    [
        [
            'id' => 'title',
            'name' => 'Name',
            'type' => 'text',
            'hidden' => false,
            'required' => true,
            'logic' => [
                'conditions' => [
                    'operatorIdentifier' => 'or',
                    'children' => [
                        [
                            'identifier' => 'user',
                            'value' => [
                                'operator' => 'is_not_empty',
                                'property_meta' => [
                                    'id' => '93ea3198-353f-440b-8dc9-2ac9a7bee124',
                                    'type' => 'select',
                                ],
                                'value' => true,
                            ],
                        ],
                        [
                            'identifier' => 'email',
                            'value' => [
                                'operator' => 'contains',
                                'property_meta' => [
                                    'id' => '93ea3198-353f-440b-8dc9-2ac9a7bee222',
                                    'type' => 'email',
                                ],
                                'value' => 'abc',
                            ],
                        ],
                    ],
                ],
                'actions' => ['make-it-optional'],
            ],
        ],
        ['93ea3198-353f-440b-8dc9-2ac9a7bee124' => [], '93ea3198-353f-440b-8dc9-2ac9a7bee222' => ['abc']],
        false,
    ],
    [
        [
            'id' => 'text_field',
            'name' => 'Required if checked',
            'type' => 'text',
            'hidden' => false,
            'logic' => [
                'conditions' => [
                    'operatorIdentifier' => 'and',
                    'children' => [
                        [
                            'identifier' => 'checkbox',
                            'value' => [
                                'operator' => 'is_checked',
                                'property_meta' => [
                                    'id' => 'checkbox_field',
                                    'type' => 'checkbox'
                                ],
                                'value' => true
                            ]
                        ]
                    ]
                ],
                'actions' => ['require-answer']
            ]
        ],
        ['checkbox_field' => true],
        true
    ],
    [
        [
            'id' => 'text_field',
            'name' => 'Required if checked',
            'type' => 'text',
            'hidden' => false,
            'logic' => [
                'conditions' => [
                    'operatorIdentifier' => 'and',
                    'children' => [
                        [
                            'identifier' => 'checkbox',
                            'value' => [
                                'operator' => 'is_checked',
                                'property_meta' => [
                                    'id' => 'checkbox_field',
                                    'type' => 'checkbox'
                                ],
                                'value' => true
                            ]
                        ]
                    ]
                ],
                'actions' => ['require-answer']
            ]
        ],
        ['checkbox_field' => false],
        false
    ],
    [
        [
            'id' => 'text_field',
            'name' => 'Required if checked',
            'type' => 'text',
            'hidden' => false,
            'logic' => [
                'conditions' => [
                    'operatorIdentifier' => 'and',
                    'children' => [
                        [
                            'identifier' => 'checkbox',
                            'value' => [
                                'operator' => 'is_checked',
                                'property_meta' => [
                                    'id' => 'checkbox_field',
                                    'type' => 'checkbox'
                                ],
                                'value' => true
                            ]
                        ]
                    ]
                ],
                'actions' => ['require-answer']
            ]
        ],
        ['checkbox_field' => null],
        false
    ]
]);
