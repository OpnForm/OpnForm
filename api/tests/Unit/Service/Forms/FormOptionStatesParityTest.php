<?php

use App\Models\Forms\Form;
use App\Service\Forms\FormOptionStates;

dataset('option states', function () {
    $cases = json_decode(file_get_contents(__DIR__ . '/../../../fixtures/form-option-states.json'), true, flags: JSON_THROW_ON_ERROR);
    foreach ($cases as $case) {
        yield $case['name'] => [$case];
    }
});

it('agrees with the browser on the options\' states', function (array $case) {
    $form = new Form();
    $form->properties = $case['properties'];
    $form->computed_variables = $case['computed_variables'] ?? [];
    $now = isset($case['now']) ? new DateTimeImmutable($case['now']) : null;

    $states = [];
    $unavailable = [];
    foreach ($case['properties'] as $property) {
        if (!FormOptionStates::hasOptionStates($property)) {
            continue;
        }
        $states[$property['id']] = FormOptionStates::fieldOptionStates($property, $case['values'], $form, $now);
        $unavailable[$property['id']] = FormOptionStates::unavailableAnswers($property, $case['values'][$property['id']] ?? null, $states[$property['id']]);
    }

    expect($states)->toBe($case['states'])
        ->and($unavailable)->toBe($case['unavailable']);
})->with('option states');
