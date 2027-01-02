<?php

use App\Events\Forms\FormSubmitted;
use App\Models\Forms\Form;
use App\Rules\PropertyValidators\DateComparisonPropertyValidator;
use App\Rules\PropertyValidators\LogicPropertyValidator;
use App\Service\Forms\FormDataNormalizer;
use App\Service\Forms\FormLogicConditionChecker;
use App\Service\Forms\FormSubmissionFormatter;
use Carbon\Carbon;

uses(Tests\TestCase::class);

function currentTimeCondition(string $operator, mixed $value): array
{
    return [
        'identifier' => 'current_date_time',
        'value' => [
            'operator' => $operator,
            'property_meta' => ['id' => 'current_date_time', 'type' => 'current_date_time'],
            'value' => $value,
        ],
    ];
}

afterEach(function (): void {
    Carbon::setTestNow();
});

it('compares the current time to a moment', function (string $operator, string $now, bool $expected): void {
    Carbon::setTestNow(Carbon::parse($now));

    expect(FormLogicConditionChecker::conditionsMet(currentTimeCondition($operator, '2026-12-10T09:00:00-08:00'), []))
        ->toBe($expected);
})->with([
    'before, a minute earlier' => ['before', '2026-12-10T16:59:00Z', true],
    'before, at the moment' => ['before', '2026-12-10T17:00:00Z', false],
    'after, at the moment' => ['after', '2026-12-10T17:00:00Z', false],
    'after, a second later' => ['after', '2026-12-10T17:00:01Z', true],
    'on or before, at the moment' => ['on_or_before', '2026-12-10T17:00:00Z', true],
    'on or before, a second later' => ['on_or_before', '2026-12-10T17:00:01Z', false],
    'on or after, at the moment' => ['on_or_after', '2026-12-10T17:00:00Z', true],
    'on or after, a second earlier' => ['on_or_after', '2026-12-10T16:59:59Z', false],
]);

it('is not met without a moment to compare to', function (mixed $value): void {
    expect(FormLogicConditionChecker::conditionsMet(currentTimeCondition('before', $value), []))->toBeFalse()
        ->and(FormLogicConditionChecker::conditionsMet(currentTimeCondition('after', $value), []))->toBeFalse();
})->with([null, '', 'tomorrow', '2026-13-01T00:00:00Z']);

it('decides the condition at the moment it is given, such as when the submission was made', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-12-11T00:00:00Z'));
    $conditions = ['operatorIdentifier' => 'and', 'children' => [currentTimeCondition('before', '2026-12-10T00:00:00Z')]];

    expect(FormLogicConditionChecker::conditionsMetWithForm($conditions, [], null))->toBeFalse()
        ->and(FormLogicConditionChecker::conditionsMetWithForm($conditions, [], null, Carbon::parse('2026-12-09T23:59:00Z')))->toBeTrue();
});

it('accepts conditions on the current time in field logic', function (): void {
    $property = [
        'id' => 'early_bird',
        'name' => 'Early bird',
        'type' => 'checkbox',
        'logic' => [
            'conditions' => ['operatorIdentifier' => 'and', 'children' => [currentTimeCondition('after', '2026-12-10T00:00:00-08:00')]],
            'actions' => ['hide-block'],
        ],
    ];

    expect((new LogicPropertyValidator())->validate($property, 0, ['properties' => [$property], 'computed_variables' => []]))
        ->toBeEmpty();

    $normalized = app(FormDataNormalizer::class)->normalize(['properties' => [$property], 'computed_variables' => []]);
    expect($normalized['properties'][0]['logic']['conditions']['children'][0])
        ->toBe(currentTimeCondition('after', '2026-12-10T00:00:00-08:00'));
});

it('rejects operators the current time does not have', function (): void {
    $property = [
        'id' => 'early_bird',
        'name' => 'Early bird',
        'type' => 'checkbox',
        'logic' => [
            'conditions' => ['operatorIdentifier' => 'and', 'children' => [currentTimeCondition('equals', '2026-12-10T00:00:00Z')]],
            'actions' => ['hide-block'],
        ],
    ];

    expect((new LogicPropertyValidator())->validate($property, 0, ['properties' => [$property], 'computed_variables' => []]))
        ->toHaveKey('logic.conditions.children.0.value.operator');
});

it('rejects a moment that is not a date and time', function (mixed $value): void {
    $property = [
        'id' => 'early_bird',
        'name' => 'Early bird',
        'type' => 'checkbox',
        'logic' => [
            'conditions' => ['operatorIdentifier' => 'and', 'children' => [currentTimeCondition('before', $value)]],
            'actions' => ['hide-block'],
        ],
    ];

    expect((new DateComparisonPropertyValidator())->validate($property, 0, ['properties' => [$property]]))
        ->toHaveKey('logic.conditions.children.0.value.value');
})->with(['', 'tomorrow', '<span mention mention-field-id="early_bird">Early bird</span>']);

it('takes the time a submission was made from the event, even for a retry made later', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-12-11T00:00:00Z'));
    $event = new FormSubmitted(new Form(), []);
    expect($event->submissionTime()->toIso8601ZuluString())->toBe('2026-12-11T00:00:00Z');

    $event->submissionMadeAt = Carbon::parse('2026-12-09T12:00:00Z');
    expect($event->submissionTime()->toIso8601ZuluString())->toBe('2026-12-09T12:00:00Z');
});

it('hides fields in notifications as the logic did when the submission was made', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-12-11T00:00:00Z'));
    $form = new Form();
    $form->properties = [[
        'id' => 'early_bird_code',
        'name' => 'Early bird code',
        'type' => 'text',
        'hidden' => false,
        'logic' => [
            'conditions' => ['operatorIdentifier' => 'and', 'children' => [currentTimeCondition('on_or_after', '2026-12-10T00:00:00Z')]],
            'actions' => ['hide-block'],
        ],
    ]];
    $data = ['early_bird_code' => 'EARLY'];

    expect((new FormSubmissionFormatter($form, $data))->outputStringsOnly()->getFieldsWithValue())->toBe([])
        ->and((new FormSubmissionFormatter($form, $data))->outputStringsOnly()->decideLogicAt(Carbon::parse('2026-12-09T00:00:00Z'))->getFieldsWithValue())
        ->toHaveCount(1);
});
