<?php

use App\Models\Forms\Form;
use App\Service\Forms\FormLogicPropertyResolver;

dataset('fields hidden by logic', function (): \Generator {
    $cases = json_decode(file_get_contents(__DIR__ . '/../../../fixtures/form-logic-hidden-answers.json'), true, flags: JSON_THROW_ON_ERROR);
    foreach ($cases as $case) {
        yield $case['name'] => [$case];
    }
});

it('agrees with the browser on the fields logic hides', function (array $case): void {
    $form = new Form();
    $form->properties = $case['properties'];
    $form->computed_variables = $case['computed_variables'] ?? [];

    expect(FormLogicPropertyResolver::fieldsHiddenByLogic($case['answers'], $form))->toBe($case['hidden']);
})->with('fields hidden by logic');
