<?php

namespace App\Service\Forms;

use App\Models\Forms\Form;
use DateTimeInterface;

/**
 * Each option of a select or multi-select, and its "Other" choice, is at any moment available,
 * closed (shown greyed out, with an optional note such as "Full") or hidden. Only available ones can
 * be chosen. An option starts in its default state and may have one logic rule: an option available
 * by default can be hidden or closed, a hidden one shown, a closed one opened.
 * Keep in sync with client/lib/forms/option-states.js.
 */
class FormOptionStates
{
    public const AVAILABLE = 'available';

    public const CLOSED = 'closed';

    public const HIDDEN = 'hidden';

    /** The actions a rule may take, by the option's default state */
    public const ACTIONS = [
        self::AVAILABLE => ['hide-option', 'close-option'],
        self::HIDDEN => ['show-option'],
        self::CLOSED => ['open-option'],
    ];

    private const ACTION_STATES = [
        'hide-option' => self::HIDDEN,
        'close-option' => self::CLOSED,
        'show-option' => self::AVAILABLE,
        'open-option' => self::AVAILABLE,
    ];

    public static function defaultState(mixed $option): string
    {
        $state = is_array($option) ? ($option['default_state'] ?? null) : null;

        return in_array($state, [self::HIDDEN, self::CLOSED], true) ? $state : self::AVAILABLE;
    }

    /**
     * The option's state for these answers.
     *
     * @param  mixed  $option  An option, or a field's other_option
     * @param  array  $values  The answers that count
     * @param  DateTimeInterface|null  $now  The moment to decide conditions on the current time at
     */
    public static function optionState(mixed $option, array $values, Form $form, ?DateTimeInterface $now = null): string
    {
        $state = self::defaultState($option);
        $conditions = is_array($option) ? ($option['logic']['conditions'] ?? null) : null;
        $action = is_array($option) ? ($option['logic']['actions'][0] ?? null) : null;
        if (!is_array($conditions) || !in_array($action, self::ACTIONS[$state], true)) {
            return $state;
        }

        return FormLogicConditionChecker::conditionsMetWithForm($conditions, $values, $form, $now)
            ? self::ACTION_STATES[$action]
            : $state;
    }

    public static function options(array $property): array
    {
        $options = $property[$property['type'] ?? '']['options'] ?? $property['options'] ?? [];

        return is_array($options) ? array_values(array_filter($options, 'is_array')) : [];
    }

    /** Whether the field has "Other": the respondent's own answer. */
    public static function allowsOther(array $property): bool
    {
        return ($property['allow_creation'] ?? false) === true;
    }

    /** Whether any option of the field, or its Other, may be anything but available. */
    public static function hasOptionStates(array $property): bool
    {
        if (!in_array($property['type'] ?? null, ['select', 'multi_select'], true)) {
            return false;
        }
        $varies = fn ($option) => self::defaultState($option) !== self::AVAILABLE
            || is_array(is_array($option) ? ($option['logic']['conditions'] ?? null) : null);

        foreach (self::options($property) as $option) {
            if ($varies($option)) {
                return true;
            }
        }

        return self::allowsOther($property) && $varies($property['other_option'] ?? null);
    }

    /**
     * The states of the field's options, by option name, and of its Other (null without Other).
     *
     * @return array{options: array<string, string>, other: string|null}
     */
    public static function fieldOptionStates(array $property, array $values, Form $form, ?DateTimeInterface $now = null): array
    {
        $options = [];
        foreach (self::options($property) as $option) {
            if (isset($option['name']) && (is_string($option['name']) || is_numeric($option['name']))) {
                $options[(string) $option['name']] = self::optionState($option, $values, $form, $now);
            }
        }

        return [
            'options' => $options,
            'other' => self::allowsOther($property) ? self::optionState($property['other_option'] ?? null, $values, $form, $now) : null,
        ];
    }

    /**
     * The chosen answers that cannot be chosen now: unavailable options, and the respondent's own answer
     * while Other is unavailable. An own answer is one that is no option at all, hidden ones included.
     */
    public static function unavailableAnswers(array $property, mixed $value, array $states): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        $answers = is_array($value) ? array_values($value) : [$value];

        return array_values(array_filter($answers, function ($answer) use ($states) {
            if ((is_string($answer) || is_numeric($answer)) && array_key_exists((string) $answer, $states['options'])) {
                return $states['options'][(string) $answer] !== self::AVAILABLE;
            }

            return $states['other'] !== null && $states['other'] !== self::AVAILABLE;
        }));
    }
}
