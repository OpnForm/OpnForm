import { describe, expect, it } from 'vitest'
import {
  DATE_FORMAT_PRESETS,
  formatDate,
  patternFromTyped,
  typedFromPattern,
} from '../../lib/forms/date-format.js'

const march31 = new Date(2027, 2, 31)

describe('date formats', () => {
  it('reads a typed format in any case, the spreadsheet way', () => {
    expect(patternFromTyped('dd/mm/yyyy')).toEqual({ pattern: 'dd/MM/yyyy' })
    expect(patternFromTyped('DD/MM/YYYY')).toEqual({ pattern: 'dd/MM/yyyy' })
    expect(patternFromTyped('dddd, mmmm d, yyyy')).toEqual({ pattern: 'EEEE, MMMM d, yyyy' })
    expect(patternFromTyped('ddd d mmm yy')).toEqual({ pattern: 'EEE d MMM yy' })
    expect(patternFromTyped('dd "de" mmmm')).toEqual({ pattern: "dd 'de' MMMM" })
    expect(patternFromTyped("d 'of' mmmm")).toEqual({ pattern: "d 'of' MMMM" })
    expect(patternFromTyped(`d "it's" m`)).toEqual({ pattern: "d 'it''s' M" })
  })

  it('says what is wrong with a typed format', () => {
    expect(patternFromTyped('').error).toMatch(/Enter a format/)
    expect(patternFromTyped('dd of mmmm').error).toMatch(/quotes/)
    expect(patternFromTyped('mmmmm').error).toMatch(/too long/)
    expect(patternFromTyped('dd "de mmmm').error).toMatch(/Close the quotes/)
    expect(patternFromTyped('"today"').error).toMatch(/at least one/)
  })

  it('gives back what was typed, for every common format and quoted words', () => {
    for (const pattern of DATE_FORMAT_PRESETS) {
      expect(patternFromTyped(typedFromPattern(pattern))).toEqual({ pattern })
    }
    expect(typedFromPattern("dd 'de' MMMM")).toBe('dd "de" mmmm')
    expect(typedFromPattern("d 'it''s' M")).toBe(`d "it's" m`)
  })

  it('formats with the names of the form\'s language', () => {
    expect(formatDate(march31, 'EEEE, MMMM d, yyyy')).toBe('Wednesday, March 31, 2027')
    expect(formatDate(march31, 'EEE d MMM yyyy', 'fr')).toBe('mer. 31 mars 2027')
    expect(formatDate(march31, "d 'de' MMMM 'de' yyyy", 'es')).toBe('31 de marzo de 2027')
    // Declined in a date, as Russian does.
    expect(formatDate(march31, 'd MMMM yyyy', 'ru')).toBe('31 марта 2027')
  })

  it('falls back to the default format for a broken one', () => {
    expect(formatDate(march31, 'dd/MM/yyyy of')).toBe('31/03/2027')
  })
})
