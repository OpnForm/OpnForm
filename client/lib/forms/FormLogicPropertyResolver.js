import { conditionsMet } from './FormLogicConditionChecker'

export function resolveFieldState(field, formData, properties) {
  const { logic, hidden, required, disabled } = field
  const actions = logic && conditionsMet(logic.conditions, formData, properties)
    ? logic.actions || []
    : []

  return {
    hidden: hidden ? !actions.includes('show-block') : actions.includes('hide-block'),
    required: required ? !actions.includes('make-it-optional') : actions.includes('require-answer'),
    disabled: disabled ? !actions.includes('enable-block') : actions.includes('disable-block')
  }
}
