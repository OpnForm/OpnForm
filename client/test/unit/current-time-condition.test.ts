import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { computed } from 'vue'
import { conditionsMet } from '~/lib/forms/FormLogicConditionChecker'
import { noteServerTime, refreshCurrentTime, setServerTime } from '~/lib/forms/current-time'

const currentTimeCondition = (operator: string, value: unknown) => ({
  value: {
    operator,
    property_meta: { id: 'current_date_time', type: 'current_date_time' },
    value,
  },
})

describe('conditions on the current date and time', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    vi.setSystemTime(new Date('2026-12-10T17:00:00Z'))
    setServerTime(new Date().toISOString())
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it.each([
    ['before', '2026-12-10T09:00:01-08:00', true],
    ['before', '2026-12-10T09:00:00-08:00', false],
    ['after', '2026-12-10T08:59:59-08:00', true],
    ['after', '2026-12-10T09:00:00-08:00', false],
    ['on_or_before', '2026-12-10T09:00:00-08:00', true],
    ['on_or_before', '2026-12-10T08:59:59-08:00', false],
    ['on_or_after', '2026-12-10T09:00:00-08:00', true],
    ['on_or_after', '2026-12-10T09:00:01-08:00', false],
  ])('%s %s is %s', (operator, value, expected) => {
    expect(conditionsMet(currentTimeCondition(operator, value), {})).toBe(expected)
  })

  it.each([null, '', 'tomorrow'])('is not met without a moment to compare to (%s)', (value) => {
    expect(conditionsMet(currentTimeCondition('before', value), {})).toBe(false)
    expect(conditionsMet(currentTimeCondition('after', value), {})).toBe(false)
  })

  it('follows the server clock rather than this device', () => {
    setServerTime('2026-12-10T18:00:00Z')
    expect(conditionsMet(currentTimeCondition('after', '2026-12-10T17:30:00Z'), {})).toBe(true)
  })

  it('measures the server clock when the form arrived, not when it is shown', () => {
    noteServerTime('2026-12-10T18:00:00.000Z') // server one hour ahead
    vi.advanceTimersByTime(10 * 60 * 1000) // the form is shown from the cache ten minutes later
    setServerTime('2026-12-10T18:00:00.000Z')
    expect(conditionsMet(currentTimeCondition('after', '2026-12-10T18:09:00Z'), {})).toBe(true)
    expect(conditionsMet(currentTimeCondition('after', '2026-12-10T18:11:00Z'), {})).toBe(false)
  })

  it('decides logic again when the time is refreshed', () => {
    const shown = computed(() => conditionsMet(currentTimeCondition('before', '2026-12-10T17:00:30Z'), {}))
    expect(shown.value).toBe(true)

    vi.advanceTimersByTime(31000)
    expect(shown.value).toBe(true)

    refreshCurrentTime()
    expect(shown.value).toBe(false)
  })
})
