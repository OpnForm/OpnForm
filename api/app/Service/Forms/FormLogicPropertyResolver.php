<?php

namespace App\Service\Forms;

use App\Models\Forms\Form;
use DateTimeInterface;

class FormLogicPropertyResolver
{
    private $property = [];

    private $formData = [];

    private $logic = false;

    /**
     * @param  DateTimeInterface|null  $now  The moment to decide conditions on the current time at, e.g.
     *                                       when the submission was made; the current time if null
     */
    public function __construct(private array $prop, private array $values, private ?Form $form = null, private ?DateTimeInterface $now = null)
    {
        $this->property = $prop;
        $this->formData = $values;
        $this->logic = isset($this->property['logic']) ? $this->property['logic'] : false;
    }

    public static function isRequired(array $property, array $values, ?Form $form = null, ?DateTimeInterface $now = null): bool
    {
        return (new self($property, $values, $form, $now))->shouldBeRequired();
    }

    public static function isHidden(array $property, array $values, ?Form $form = null, ?DateTimeInterface $now = null): bool
    {
        return (new self($property, $values, $form, $now))->shouldBeHidden();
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
    public static function fieldsHiddenByLogic(array $values, Form $form, ?DateTimeInterface $now = null): array
    {
        $fields = array_values(array_filter($form->properties ?? [], function ($property) {
            return is_array($property)
                && isset($property['id'], $property['type'])
                && !empty($property['logic'])
                && !str_starts_with($property['type'], 'nf-')
                && !self::carriesHiddenValue($property);
        }));

        $hidden = [];
        for ($round = 0; $round <= count($fields); $round++) {
            $visibleValues = array_diff_key($values, array_flip($hidden));
            $next = [];
            foreach ($fields as $field) {
                $fieldValues = array_key_exists($field['id'], $values)
                    ? $visibleValues + [$field['id'] => $values[$field['id']]]
                    : $visibleValues;
                if (self::isHidden($field, $fieldValues, $form, $now)) {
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
        if ($this->form) {
            return FormLogicConditionChecker::conditionsMetWithForm(
                $this->logic['conditions'],
                $this->formData,
                $this->form,
                $this->now
            );
        }

        return FormLogicConditionChecker::conditionsMet($this->logic['conditions'], $this->formData);
    }

    public function shouldBeRequired(): bool
    {
        // Default required to false if not set
        $isRequired = $this->property['required'] ?? false;

        if (! $this->logic) {
            return $isRequired;
        }

        $conditionsMet = $this->evaluateConditions();

        // If conditions are met and we have actions
        if ($conditionsMet && !empty($this->logic['actions'])) {
            // If field is required but should be made optional
            if ($isRequired && (in_array('make-it-optional', $this->logic['actions']) || in_array('hide-block', $this->logic['actions']))) {
                return false;
            }
            // If field is not required but should be required
            if (!$isRequired && in_array('require-answer', $this->logic['actions'])) {
                return true;
            }
        }

        return $isRequired;
    }

    public function shouldBeHidden(): bool
    {
        $this->property['hidden'] = $this->property['hidden'] ?? false;

        if (! $this->logic) {
            return $this->property['hidden'];
        }

        $conditionsMet = $this->evaluateConditions();
        if ($conditionsMet && $this->property['hidden'] && count($this->logic['actions']) > 0 && in_array('show-block', $this->logic['actions'])) {
            return false;
        } elseif ($conditionsMet && ! $this->property['hidden'] && count($this->logic['actions']) > 0 && in_array('hide-block', $this->logic['actions'])) {
            return true;
        } else {
            return $this->property['hidden'];
        }
    }
}
