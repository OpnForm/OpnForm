import { describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import { useFieldState } from '../../lib/forms/composables/useFieldState.js'
import { conditionsMet } from '../../lib/forms/FormLogicConditionChecker.js'

describe('conditional field state', () => {
  it('evaluates a rule once per edit for all three flags and uses the latest computed values', () => {
    const condition = vi.fn(() => ({
      property_meta: { type: 'computed', id: 'cv_total', result_type: 'number' },
      operator: 'greater_than',
      value: 10
    }))
    const field = {
      id: 'note',
      logic: {
        conditions: { get value() { return condition() } },
        actions: ['hide-block', 'disable-block', 'require-answer']
      }
    }
    const totals = ref({ cv_total: 11 })
    const state = useFieldState(ref({ cv_total: 100 }), ref({ properties: [field] }), ref({}), totals)
    expect(state.getState(field)).toMatchObject({ hidden: true, required: true, disabled: true })
    expect(condition).toHaveBeenCalledTimes(1)
    totals.value.cv_total = 0
    expect(state.getState(field)).toMatchObject({ hidden: false, required: false, disabled: false })
    expect(condition).toHaveBeenCalledTimes(2)
  })

  it('keeps date metadata reactive across edits, field replacement and removal', () => {
    const date = { id: 'date', type: 'date', with_time: false }
    const field = {
      id: 'note', logic: {
        conditions: { value: {
          property_meta: { type: 'date', id: 'date', with_time: true },
          operator: 'equals', value: '<span mention="true" mention-field-id="start">Start</span>'
        } },
        actions: ['hide-block']
      }
    }
    const data = ref({ date: '2026-10-30T10:00:00Z', start: '2026-10-30T11:00:00Z' })
    const form = ref({ properties: [date, field] })
    const state = useFieldState(data, form, ref({}))
    expect(state.getState(field).hidden).toBe(true)
    form.value.properties[0].with_time = true
    expect(state.getState(field).hidden).toBe(false)
    data.value.start = data.value.date
    expect(state.getState(field).hidden).toBe(true)
    data.value.start = '2026-10-30T11:00:00Z'
    form.value.properties = [field, { ...date, with_time: false }]
    expect(state.getState(field).hidden).toBe(true)
    form.value.properties.pop()
    expect(state.getState(field).hidden).toBe(false)
  })

  it.each(['and', 'or'])('short-circuits %s groups without scanning fields for text conditions', (operatorIdentifier) => {
    const properties = [{ id: 'input', type: 'text' }]
    const find = vi.spyOn(properties, 'find')
    const unused = vi.fn()
    const first = { value: { property_meta: { type: 'text', id: 'input' }, operator: 'equals', value: 'yes' } }
    const children = [first, { get value() { return unused() } }]
    const input = operatorIdentifier === 'or' ? 'yes' : 'no'
    expect(conditionsMet({ operatorIdentifier, children }, { input }, properties)).toBe(operatorIdentifier === 'or')
    expect(find).not.toHaveBeenCalled()
    expect(unused).not.toHaveBeenCalled()
    expect(conditionsMet({ operatorIdentifier, children: [] }, {}, properties)).toBe(false)
  })
})
