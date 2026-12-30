import { describe, expect, it } from 'vitest'
import { formatNumberValue, getNumberFormatConfig, parseFormattedNumber } from '../../composables/useNumberFormat.js'

describe('formatted number answers', () => {
  const format = getNumberFormatConfig({
    number_format: 'custom',
    number_decimal_separator: ',',
    number_thousands_separator: '.',
    number_suffix: ' €',
  })
  it.each([['0', '0 €'], ['-1234.50', '-1.234,50 €'], ['1000000', '1.000.000 €']])(
    'preserves the answer %s through formatting and editing', (answer, display) => {
      expect(formatNumberValue(answer, format)).toBe(display)
      expect(parseFormattedNumber(display, format)).toBe(answer)
    },
  )
  it('keeps a missing value separate from zero', () => {
    expect(formatNumberValue(null, format)).toBe('')
    expect(formatNumberValue(0, format)).toBe('0 €')
  })
})
