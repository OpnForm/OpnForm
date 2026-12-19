import { describe, expect, it } from 'vitest'
import { applyExclusiveOptions, exclusiveOptionNames } from '../../lib/forms/exclusive-options.js'
import { getFieldOptions } from '../../lib/forms/field-options.js'

const none = new Set(['None of the above'])

describe('exclusiveOptionNames', () => {
  it('reads the exclusive options of a multi-select, from either place options are kept', () => {
    const options = [{ name: 'Paddler' }, { name: 'None of the above', exclusive: true }]
    expect([...exclusiveOptionNames({ type: 'multi_select', multi_select: { options } })]).toEqual(['None of the above'])
    expect([...exclusiveOptionNames({ type: 'multi_select', options })]).toEqual(['None of the above'])
  })

  it('has none on a single select', () => {
    expect(exclusiveOptionNames({ type: 'select', select: { options: [{ name: 'None', exclusive: true }] } }).size).toBe(0)
  })

  it('passes the setting on to the inputs, for multi-selects only', () => {
    const options = [{ name: 'None', exclusive: true }]
    expect(getFieldOptions({ type: 'multi_select', options })[0].exclusive).toBe(true)
    expect(getFieldOptions({ type: 'select', options })[0]).not.toHaveProperty('exclusive')
  })
})

describe('applyExclusiveOptions', () => {
  it('unticks every other answer, own answers included, when an exclusive option is chosen', () => {
    expect(applyExclusiveOptions(['Paddler', 'Photographer'], ['Paddler', 'Photographer', 'None of the above'], none))
      .toEqual(['None of the above'])
  })

  it('unticks the exclusive option when anything else is chosen', () => {
    expect(applyExclusiveOptions(['None of the above'], ['None of the above', 'Paddler'], none)).toEqual(['Paddler'])
    expect(applyExclusiveOptions(['None of the above'], ['None of the above', 'Photographer'], none)).toEqual(['Photographer'])
  })

  it('lets exclusive options untick each other', () => {
    const both = new Set(['None of the above', 'Prefer not to say'])
    expect(applyExclusiveOptions(['None of the above'], ['None of the above', 'Prefer not to say'], both))
      .toEqual(['Prefer not to say'])
  })

  it('keeps the last exclusive option when answers arrive all at once, such as from a link', () => {
    expect(applyExclusiveOptions(null, ['Paddler', 'None of the above'], none)).toEqual(['None of the above'])
  })

  it('leaves answers alone when nothing is added', () => {
    const answers = ['Paddler']
    expect(applyExclusiveOptions(['Paddler', 'Steerer'], answers, none)).toBe(answers)
    expect(applyExclusiveOptions(null, null, none)).toBe(null)
  })
})
