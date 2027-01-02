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

    public static function isDisabled(array $property, array $values, ?Form $form = null): bool
    {
        $disabled = (bool) ($property['disabled'] ?? false);
        $action = $disabled ? 'enable-block' : 'disable-block';
        if (!in_array($action, $property['logic']['actions'] ?? [], true)) {
            return $disabled;
        }

        return (new self($property, new FormLogicConditionChecker($values, $form)))->evaluateConditions() ? !$disabled : $disabled;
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
