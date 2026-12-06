import { afterEach, describe, expect, it, vi } from 'vitest'
import { readFileSync } from 'node:fs'
import { fieldOptionStates, hasOptionStates, settleOptionAnswers, unavailableAnswers } from '~/lib/forms/option-states'
import { evaluateComputedVariables } from '~/composables/components/useParseMention.js'

const cases = JSON.parse(readFileSync(new URL('../../../api/tests/fixtures/form-option-states.json', import.meta.url), 'utf8'))

afterEach(() => {
  vi.useRealTimers()
})

describe('option states, as the API decides them', () => {
  it.each(cases)('$name', ({ properties, computed_variables, now, values, states, unavailable }) => {
    if (now) vi.useFakeTimers({ now: new Date(now), toFake: ['Date'] })
    const form = { properties, computed_variables }
    const data = { ...values, ...evaluateComputedVariables(form, values) }

    const gotStates = {}
    const gotUnavailable = {}
    for (const field of properties.filter(hasOptionStates)) {
      gotStates[field.id] = fieldOptionStates(field, data, properties)
      gotUnavailable[field.id] = unavailableAnswers(field, values[field.id], gotStates[field.id])
    }

    expect(gotStates).toEqual(states)
    expect(gotUnavailable).toEqual(unavailable)
  })
})

const condition = (field, type, operator, value) => ({
  operatorIdentifier: 'and',
  children: [{ identifier: field, value: { operator, property_meta: { id: field, type }, value } }],
})
const select = (id, options, extra = {}) => ({ id, name: id, type: 'select', hidden: false, select: { options }, ...extra })
const multi = (id, options, extra = {}) => ({ id, name: id, type: 'multi_select', hidden: false, multi_select: { options }, ...extra })

describe('settleOptionAnswers', () => {
  it('takes away a choice another answer makes unavailable, and leaves the rest', () => {
    const properties = [
      select('program', [{ name: 'Full season' }, { name: 'Summer' }]),
      multi('days', [{ name: 'Monday' }, { name: 'Weekend', logic: { conditions: condition('program', 'select', 'equals', 'Summer'), actions: ['hide-option'] } }]),
    ]
    const result = settleOptionAnswers(properties, { program: 'Summer', days: ['Monday', 'Weekend'] })
    expect(result.values).toEqual({ program: 'Summer', days: ['Monday'] })
    expect(result.removed).toEqual({ days: ['Weekend'] })
  })

  it('repeats until nothing changes, as taking a choice away can close another', () => {
    const properties = [
      select('fee', [{ name: 'Early bird', default_state: 'closed' }, { name: 'Regular' }]),
      select('plan', [{ name: 'Two payments', logic: { conditions: condition('fee', 'select', 'is_empty', null), actions: ['close-option'] } }, { name: 'In full' }]),
    ]
    const result = settleOptionAnswers(properties, { fee: 'Early bird', plan: 'Two payments' })
    expect(result.values).toEqual({ fee: null, plan: null })
    expect(result.removed).toEqual({ fee: ['Early bird'], plan: ['Two payments'] })
  })

  it('does not bring a choice back when what took it away goes', () => {
    const properties = [
      select('size', [{ name: 'S' }, { name: 'XL', logic: { conditions: condition('size', 'select', 'equals', 'XL'), actions: ['close-option'] } }]),
    ]
    const result = settleOptionAnswers(properties, { size: 'XL' })
    expect(result.values).toEqual({ size: null })
    expect(result.removed).toEqual({ size: ['XL'] })
  })

  it('takes away the respondent\'s own answer while Other is hidden', () => {
    const properties = [multi('role', [{ name: 'Paddler' }], { allow_creation: true, other_option: { default_state: 'hidden' } })]
    const result = settleOptionAnswers(properties, { role: ['Paddler', 'Team manager'] })
    expect(result.values).toEqual({ role: ['Paddler'] })
  })

  it('leaves alone the answers to fields logic hides, until they are shown', () => {
    const properties = [
      select('program', [{ name: 'Full season' }, { name: 'Summer' }]),
      select('size', [{ name: 'XXS', default_state: 'hidden' }], {
        logic: { conditions: condition('program', 'select', 'equals', 'Summer'), actions: ['hide-block'] },
      }),
    ]
    expect(settleOptionAnswers(properties, { program: 'Summer', size: 'XXS' }).removed).toEqual({})
    expect(settleOptionAnswers(properties, { program: 'Full season', size: 'XXS' }).removed).toEqual({ size: ['XXS'] })
  })

  it('leaves the answers alone when no field has option states', () => {
    const values = { program: 'Summer' }
    expect(settleOptionAnswers([select('program', [{ name: 'Summer' }])], values)).toEqual({ values, removed: {} })
  })
})
