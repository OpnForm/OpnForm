<?php

namespace App\Service\Forms;

use App\Models\Forms\Form;

class FormLogicPropertyResolver
{
    private ?bool $conditionsMet = null;

    public function __construct(private readonly array $property, private readonly FormLogicConditionChecker $checker)
    {
    }

    public static function isRequired(array $property, array $values, ?Form $form = null): bool
    {
        return (new self($property, new FormLogicConditionChecker($values, $form)))->shouldBeRequired();
    }

    public static function isHidden(array $property, array $values, ?Form $form = null): bool
    {
        return (new self($property, new FormLogicConditionChecker($values, $form)))->shouldBeHidden();
    }

    /**
     * Whether the field is hidden in the form to carry a value: a URL parameter, a default value or a
     * generated ID. Logic never shows it, so its answer is kept although respondents never see it.
     * Keep in sync with carriesHiddenValue in client/lib/forms/hidden-by-logic.js.
     */
    public static function carriesHiddenValue(array $property): bool
    {
        if (!($property['hidden'] ?? false)) {
            return false;
        }
        if (($property['generates_uuid'] ?? false) || ($property['generates_auto_increment_id'] ?? false)) {
            return true;
        }
        $actions = $property['logic']['actions'] ?? [];

        return !(is_array($actions) && in_array('show-block', $actions, true));
    }

    /**
     * The ids of the fields the form's logic hides from a respondent with these answers: fields shown
     * in the form that logic hides, and fields hidden in the form that logic shows while its
     * conditions are not met. Their answers count for nothing: they are neither validated nor kept,
     * and the logic of other fields does not see them, so a field that depends on a hidden field is
     * decided as if that field had no answer, as the respondent sees it. Fields that carry a hidden
     * value keep theirs (see carriesHiddenValue).
     *
     * Each round decides every field from the answers to the fields not hidden in the round before,
     * and from its own answer, so a field that hides itself once answered stays hidden. Fields that
     * depend on one another without a loop settle within as many rounds as there are such fields; a
     * loop that never settles ends with the last round.
     * Keep in sync with fieldsHiddenByLogic in client/lib/forms/hidden-by-logic.js.
     */
    public static function fieldsHiddenByLogic(array $values, Form $form): array
    {
        $fields = array_values(array_filter($form->properties ?? [], function ($property): bool {
            return is_array($property)
                && isset($property['id'], $property['type'])
                && !empty($property['logic'])
                && !str_starts_with($property['type'], 'nf-')
                && !self::carriesHiddenValue($property);
        }));

        $hidden = [];
        for ($round = 0; $round <= count($fields); $round++) {
            $visibleValues = array_diff_key($values, array_flip($hidden));
            $checker = new FormLogicConditionChecker($visibleValues, $form);
            $next = [];
            foreach ($fields as $field) {
                $fieldChecker = in_array($field['id'], $hidden, true) && array_key_exists($field['id'], $values)
                    ? new FormLogicConditionChecker($visibleValues + [$field['id'] => $values[$field['id']]], $form)
                    : $checker;
                if ((new self($field, $fieldChecker))->shouldBeHidden()) {
                    $next[] = $field['id'];
                }
            }
            if ($next === $hidden) {
                break;
            }
            $hidden = $next;
        }

        return $hidden;
    }

    private function evaluateConditions(): bool
    {
        return $this->conditionsMet ??= $this->checker->matches($this->property['logic']['conditions']);
    }

    public function shouldBeRequired(): bool
    {
        // Default required to false if not set
        $isRequired = $this->property['required'] ?? false;

        if (empty($this->property['logic'])) {
            return $isRequired;
        }

        if (!$this->evaluateConditions()) {
            return $isRequired;
        }

        $actions = $this->property['logic']['actions'] ?? [];
        if ($isRequired) {
            return !in_array('make-it-optional', $actions) && !in_array('hide-block', $actions);
        }

        return in_array('require-answer', $actions);
    }

    public function shouldBeHidden(): bool
    {
        $hidden = $this->property['hidden'] ?? false;

        if (empty($this->property['logic'])) {
            return $hidden;
        }

        if (!$this->evaluateConditions()) {
            return $hidden;
        }

        $actions = $this->property['logic']['actions'] ?? [];

        return $hidden ? !in_array('show-block', $actions) : in_array('hide-block', $actions);
    }
}
