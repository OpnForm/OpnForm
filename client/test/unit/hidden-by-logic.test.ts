import { describe, expect, it } from 'vitest'
import { readFileSync } from 'node:fs'
import { fieldsHiddenByLogic } from '~/lib/forms/hidden-by-logic'
import { evaluateComputedVariables } from '~/composables/components/useParseMention.js'

const cases = JSON.parse(readFileSync(new URL('../../../api/tests/fixtures/form-logic-hidden-answers.json', import.meta.url), 'utf8'))

describe('fields hidden by logic, as the API decides them', () => {
  it.each(cases)('$name', ({ properties, computed_variables, answers, hidden }) => {
    const form = { properties, computed_variables }
    const withComputedValues = data => ({ ...data, ...evaluateComputedVariables(form, data) })
    expect(fieldsHiddenByLogic(properties, answers, withComputedValues)).toEqual(hidden)
  })
})
