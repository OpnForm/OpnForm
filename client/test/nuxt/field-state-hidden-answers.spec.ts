// @vitest-environment node
import { describe, it, expect } from 'vitest'
import { ref } from 'vue'
import { FormMode, createFormModeStrategy } from '~/lib/forms/FormModeStrategy'
import { useFieldState } from '~/lib/forms/composables/useFieldState'

const when = (id: string, type: string, operator: string, value: unknown, action: string) => ({
  conditions: { operatorIdentifier: 'and', children: [
    { identifier: id, value: { operator, property_meta: { id, type, result_type: 'number' }, value } },
  ] },
  actions: [action],
})

describe('field state from the answers that count', () => {
  const config = ref({
    properties: [
      { id: 'program', name: 'Program', type: 'select', hidden: false },
      { id: 'plan', name: 'Payment plan', type: 'select', hidden: false,
        logic: when('program', 'select', 'does_not_equal', 'Full season', 'hide-block') },
      { id: 'second', name: 'Second payment date', type: 'text', hidden: true, required: true,
        logic: when('plan', 'select', 'equals', 'Two payments', 'show-block') },
      { id: 'note', name: 'Note', type: 'text', hidden: false,
        logic: when('plan', 'select', 'equals', 'Two payments', 'hide-block') },
      { id: 'big', name: 'Big order', type: 'text', hidden: false,
        logic: when('cv_installments', 'computed', 'greater_than', 1, 'hide-block') },
    ],
    computed_variables: [
      { id: 'cv_installments', name: 'Installments', formula: 'IF({plan} = "Two payments", 2, 1)' },
    ],
  })
  const strategy = ref(createFormModeStrategy(FormMode.LIVE))
  const stateOf = (data: Record<string, unknown>, id: string) => {
    const fieldState = useFieldState(ref(data), config, strategy)
    return fieldState.getState(config.value.properties.find(field => field.id === id))
  }

  it('hides a field that depends on the answer to a field logic hides', () => {
    const data = { program: 'Summer', plan: 'Two payments', second: 'March 1', note: 'x', big: 'y' }
    expect(stateOf(data, 'plan').hidden).toBe(true)
    expect(stateOf(data, 'second').hidden).toBe(true)
    expect(stateOf(data, 'note').hidden).toBe(false)
    expect(stateOf(data, 'big').hidden).toBe(false)
  })

  it('decides it from the answer while that field is shown', () => {
    const data = { program: 'Full season', plan: 'Two payments', second: 'March 1', note: 'x', big: 'y' }
    expect(stateOf(data, 'second').hidden).toBe(false)
    expect(stateOf(data, 'note').hidden).toBe(true)
    expect(stateOf(data, 'big').hidden).toBe(true)
  })

  it('gives the computed variables from the answers that count', () => {
    const fieldState = useFieldState(ref({ program: 'Summer', plan: 'Two payments' }), config, strategy)
    expect(fieldState.computedValues.value.cv_installments).toBe(1)
  })

  it('gives mentions only the answers that count', () => {
    const data = { program: 'Summer', plan: 'Two payments', second: 'March 1', note: 'x', big: 'y' }
    const fieldState = useFieldState(ref(data), config, strategy)
    expect(fieldState.countedAnswers.value).toEqual({ program: 'Summer', note: 'x', big: 'y' })
  })
})
