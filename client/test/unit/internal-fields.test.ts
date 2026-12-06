import { describe, expect, it } from 'vitest'
import { canBeInternal } from '~/lib/forms/internal-fields.js'

describe('canBeInternal', () => {
  it('allows fields the team can fill in', () => {
    for (const type of ['text', 'rich_text', 'date', 'email', 'checkbox', 'select', 'multi_select', 'number', 'matrix', 'files']) {
      expect(canBeInternal({ type })).toBe(true)
    }
  })

  it('does not allow layout blocks, which take no answer', () => {
    for (const type of ['nf-page-break', 'nf-text', 'nf-divider', 'nf-image', 'nf-video', 'nf-audio', 'nf-code']) {
      expect(canBeInternal({ type })).toBe(false)
    }
  })

  it('does not allow fields only the respondent can fill in', () => {
    for (const type of ['payment', 'signature', 'barcode', 'qrcode', 'password']) {
      expect(canBeInternal({ type })).toBe(false)
    }
  })

  it('does not allow a field without a type', () => {
    expect(canBeInternal(null)).toBe(false)
    expect(canBeInternal({})).toBe(false)
  })
})
